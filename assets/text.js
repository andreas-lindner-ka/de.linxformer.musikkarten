/**
 * text.js - Spiegelbild von lib/text.php.
 *
 * Beide Seiten MUESSEN fuer dieselbe Eingabe dasselbe liefern.
 * Aenderungen hier immer in lib/text.php nachziehen; der Abgleich wird
 * von lib/selftest_text.php geprueft, sofern node erreichbar ist.
 *
 * Warum das zaehlt: der Browser fragt MusicBrainz und iTunes mit dem
 * hier bereinigten Titel und meldet das Ergebnis anschliessend an
 * api.php?action=contribute. Dort baut PHP den Cache-Schluessel aus
 * dem ROHEN Titel und wendet dabei seine eigene Fassung dieser
 * Funktionen an. Waren die beiden verschieden, landete das Jahr der
 * Live-Aufnahme unter dem Schluessel der Studioaufnahme - fuer alle
 * Nutzer, 30 Tage lang, danach auf Papier.
 *
 * Hinweis zum Namen: nicht "Text", denn window.Text ist im Browser
 * bereits die DOM-Schnittstelle fuer Textknoten.
 */
(function (root) {
  'use strict';

  /*
   * Schlagworte, die einen Klammer- oder Bindestrich-Zusatz als
   * Beiwerk ausweisen. Diese Zeichenkette muss ZEICHENGLEICH zu
   * CLEAN_TITLE_NOISE in lib/text.php sein; lib/selftest_text.php
   * vergleicht sie unmittelbar und nicht nur ueber Testfaelle.
   *
   * Bis v0.3 fehlten der Bindestrichregel hier neun Eintraege, die die
   * PHP-Fassung hatte: live, edit, expanded, bonus track,
   * radio version, re-?recorded, remastered version,
   * digitally remastered und \d{4} remaster. "Stairway to Heaven -
   * Live" blieb im Browser unveraendert und wurde serverseitig zu
   * "Stairway to Heaven" - genau die Art Abweichung, die falsche
   * Jahre erzeugt.
   */
  var NOISE =
      'remaster(?:ed)?|remastered version|single version|album version|radio edit|radio version|' +
      'mono|stereo|deluxe|edit|live|version|mix|re-?recorded|anniversary|expanded|bonus track|' +
      'digitally remastered|\\d{4} remaster';

  /*
   * Die \b um die Alternation sind nicht kosmetisch. Ohne sie griff
   * "live" in "deLIVEr" und "edit" in "mEDITation": aus "(Deliver Us)"
   * wurde der leere Titel.
   *
   * Kein u-Flag - PHPs /u setzt ebenfalls kein PCRE_UCP, \b ist damit
   * auf beiden Seiten ASCII-basiert. "Lied - Livé" bleibt deshalb in
   * beiden Fassungen unveraendert.
   */
  var RE_BRACKET = new RegExp('\\s*[\\(\\[][^\\)\\]]*\\b(' + NOISE + ')\\b[^\\)\\]]*[\\)\\]]', 'gi');
  var RE_DASH    = new RegExp('\\s*-\\s*[^-]*\\b(' + NOISE + ')\\b[^-]*$', 'i');

  function cleanTitle(t) {
    if (!t) { return ''; }
    // lastIndex zuruecksetzen: RE_BRACKET traegt das g-Flag und wird
    // wiederverwendet. Ohne das setzt der naechste Aufruf mitten im
    // Text an und findet den Zusatz nicht mehr.
    RE_BRACKET.lastIndex = 0;
    var s = String(t).replace(RE_BRACKET, '');
    s = s.replace(RE_DASH, '');
    s = s.replace(/\s*[\(\[]\s*(feat\.?|ft\.?|with)\s[^\)\]]*[\)\]]/gi, '');
    s = s.replace(/\s+-\s*(feat\.?|ft\.?)\s.*$/i, '');
    return s.replace(/^[\s\-–—]+|[\s\-–—]+$/g, '');
  }

  function primaryArtist(a) {
    if (!a) { return ''; }
    return String(a).split(/\s*(?:,|&|feat\.?|ft\.?|\bx\b|\bvs\.?\b|\/)\s*/i)[0].trim();
  }

  /**
   * Kleinschreibung, Diakritika weg, nur Buchstaben und Ziffern.
   *
   * Bekannte Abweichung zu lib/text.php bei nichtlateinischer Schrift:
   * dort schreibt der Transliterator "日本語" zu "ri ben yu" um, hier
   * bleibt die leere Zeichenkette. Die Cache-Schluessel sind davon
   * nicht betroffen (sie entstehen nur in PHP), similarity() liefert
   * hier aber 0 und verwirft jeden Treffer. Siehe den ausfuehrlichen
   * Vermerk an normalize() in lib/text.php.
   */
  // Muss Zeichen fuer Zeichen zur Ersatztabelle in normalize() von
  // lib/text.php passen. Die zweite Gruppe sind Ligaturen und
  // Digraphen ohne NFD-Zerlegung: ohne diese Zeilen wurde "ǆungla"
  // hier zu "ungla" und auf dem Server zu "dzungla".
  var PRE = [
    [/ä/g, 'ae'], [/ö/g, 'oe'], [/ü/g, 'ue'], [/ß/g, 'ss'],
    [/æ/g, 'ae'], [/œ/g, 'oe'], [/ø/g, 'o'],  [/þ/g, 'th'],
    [/ð/g, 'd'],  [/đ/g, 'd'],  [/ł/g, 'l'],  [/ı/g, 'i'],
    [/[ǆǅǄǳǲǱ]/g, 'dz'], [/[ǉǈǇ]/g, 'lj'], [/[ǌǋǊ]/g, 'nj'],
    [/[ĳĲ]/g, 'ij'], [/ﬁ/g, 'fi'], [/ﬂ/g, 'fl'], [/ﬀ/g, 'ff'],
    [/ﬃ/g, 'ffi'], [/ﬄ/g, 'ffl'],
    [/[ǽǼ]/g, 'ae'], [/[ǿǾ]/g, 'o'], [/[ŀĿ]/g, 'l'], [/ŉ/g, 'n'],
    [/İ/g, 'i'], [/ẞ/g, 'ss']
  ];

  function normalize(s) {
    if (!s) { return ''; }
    var out = String(s).toLowerCase();
    for (var i = 0; i < PRE.length; i++) {
      out = out.replace(PRE[i][0], PRE[i][1]);
    }
    return out.normalize('NFD').replace(/[\u0300-\u036f]/g, '')
              .replace(/[^a-z0-9]+/g, ' ').trim();
  }

  /** Dice-Koeffizient über Buchstabenpaare — 0 bis 1. */
  function similarity(a, b) {
    a = normalize(a); b = normalize(b);
    if (!a || !b) { return 0; }
    if (a === b) { return 1; }
    if (a.length < 2 || b.length < 2) { return 0; }

    var pa = bigrams(a), pb = bigrams(b), hits = 0, na = 0, nb = 0, k;
    for (k in pa) { na += pa[k]; }
    for (k in pb) { nb += pb[k]; if (pa[k]) { hits += Math.min(pa[k], pb[k]); } }
    return (2 * hits) / (na + nb);
  }

  function bigrams(s) {
    var m = {};
    for (var i = 0; i < s.length - 1; i++) {
      var p = s.slice(i, i + 2);
      m[p] = (m[p] || 0) + 1;
    }
    return m;
  }

  function yearFrom(s) {
    if (!s) { return null; }
    var m = String(s).match(/\b(1[89]\d{2}|20\d{2})\b/);
    if (!m) { return null; }
    var y = parseInt(m[1], 10);
    return (y >= 1900 && y <= new Date().getFullYear() + 1) ? y : null;
  }

  var MkText = {
    NOISE: NOISE,
    cleanTitle: cleanTitle,
    primaryArtist: primaryArtist,
    normalize: normalize,
    similarity: similarity,
    yearFrom: yearFrom
  };

  // Im Browser als window.MkText, unter node als Modul - Letzteres
  // braucht lib/selftest_text.php, um gegen PHP zu vergleichen.
  root.MkText = MkText;
  if (typeof module === 'object' && module.exports) { module.exports = MkText; }
}(typeof self !== 'undefined' ? self : this));
