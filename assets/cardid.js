/**
 * cardid.js - Spiegelbild von lib/cardid.php.
 *
 * Beide Seiten MUESSEN fuer dieselbe Eingabe dasselbe Fragment erzeugen.
 * Aenderungen hier immer in lib/cardid.php nachziehen; der Abgleich wird
 * in selftest.php geprueft.
 *
 * Format und Hintergrund: siehe lib/cardid.php.
 */
(function (root) {
  'use strict';

  var VERSION = 2;
  var SEP = '~';
  var MAX_READABLE = 2;

  var MAX_ARTIST = 28;
  var MAX_TITLE  = 40;

  var ISRC_RE = /^[A-Z]{2}[A-Z0-9]{3}[0-9]{7}$/;
  var SPOTIFY_ID_RE = /^[0-9A-Za-z]{22}$/;

  /** Zeichenweise kuerzen, nicht byteweise - sonst zerfaellt ein Umlaut. */
  function shorten(s, max) {
    if (!s) { return ''; }
    return Array.from(String(s)).slice(0, max).join('').trim();
  }

  /*
   * encodeURIComponent laesst !'()*~ stehen, PHPs rawurlencode kodiert
   * !'()* und laesst nur ~ stehen. Damit beide Seiten byteweise dasselbe
   * ausgeben, werden !'()* hier von Hand nachkodiert.
   */
  function esc(s) {
    if (s === null || s === undefined || s === '') { return ''; }
    var out = encodeURIComponent(String(s));
    out = out.replace(/[!'()*]/g, function (c) {
      return '%' + c.charCodeAt(0).toString(16).toUpperCase();
    });
    out = out.replace(/~/g, '%7E');
    out = out.replace(/%20/g, '+');
    return out;
  }

  function unesc(s) {
    if (s === null || s === undefined || s === '') { return ''; }
    var t = String(s).replace(/\+/g, '%20');
    try {
      return decodeURIComponent(t);
    } catch (e) {
      // Defektes Escaping lieber roh zurueckgeben als die Karte verlieren.
      return t;
    }
  }

  function isrcValid(isrc) {
    return !!isrc && ISRC_RE.test(String(isrc).toUpperCase());
  }

  function isrcClean(isrc) {
    if (!isrc) { return ''; }
    var c = String(isrc).replace(/[\s\-]+/g, '').toUpperCase();
    return isrcValid(c) ? c : '';
  }

  /**
   * Baut das Fragment (ohne fuehrendes '#').
   * @throws Error wenn die Karte keinerlei Kennung traegt.
   */
  function encode(card, withText) {
    card = card || {};
    if (withText === undefined) { withText = true; }

    var sid = String(card.spotifyId || '').trim();
    var isrc = isrcClean(card.isrc);

    var sec = '';
    if (card.durationSec && Number(card.durationSec) > 0) {
      sec = String(Math.floor(Number(card.durationSec)));
    } else if (card.durationMs && Number(card.durationMs) > 0) {
      sec = String(Math.floor(Number(card.durationMs) / 1000));
    }

    var artist = shorten(String(card.artist || '').trim(), MAX_ARTIST);
    var title  = shorten(String(card.title  || '').trim(), MAX_TITLE);

    if (!sid && !isrc && (!artist || !title)) {
      throw new Error('CardId.encode: weder Spotify-Kennung noch ISRC noch Interpret und Titel');
    }

    var fields = [sid, isrc, sec];
    if (withText && !isrc) {
      fields.push(esc(artist));
      fields.push(esc(title));
    }
    while (fields.length > 1 && fields[fields.length - 1] === '') {
      fields.pop();
    }

    return String(VERSION) + SEP + fields.join(SEP);
  }

  /**
   * Liest ein gescanntes Fragment.
   * @throws Error bei unlesbarem Format oder zu neuer Kartenversion.
   */
  function decode(fragment) {
    var f = String(fragment || '').trim().replace(/^#+/, '');

    var out = {
      version: 0,
      spotifyId: '',
      isrc: '',
      durationSec: null,
      artist: '',
      title: '',
      portable: false,
      raw: f
    };

    if (!f) { throw new Error('CardId.decode: leeres Fragment'); }

    // v1 zuerst: eine alte Kennung kann mit einer Ziffer beginnen und
    // saehe sonst wie ein Versionspraefix aus. Base62 enthaelt nie '~'.
    if (SPOTIFY_ID_RE.test(f)) {
      out.version = 1;
      out.spotifyId = f;
      return out;
    }

    var m = f.match(/^([0-9]{1,2})~([\s\S]*)$/);
    if (!m) { throw new Error('CardId.decode: unbekanntes Fragment-Format'); }

    var version = parseInt(m[1], 10);
    out.version = version;

    if (version > MAX_READABLE) {
      var err = new Error('Diese Karte nutzt Format v' + version
        + '. Bitte die Seite neu laden oder die App aktualisieren.');
      err.code = 'CARD_TOO_NEW';
      throw err;
    }

    var p = m[2].split(SEP);

    out.spotifyId = (p[0] || '').trim();
    out.isrc = isrcClean(p[1] || '');

    var sec = p[2] || '';
    if (/^[0-9]+$/.test(sec)) { out.durationSec = parseInt(sec, 10); }

    out.artist = unesc(p[3] || '');
    out.title  = unesc(p[4] || '');

    out.portable = portable(out);
    return out;
  }

  /** True, wenn die Karte auch ohne Spotify wiederauffindbar ist. */
  function portable(d) {
    if (!d) { return false; }
    if (d.isrc) { return true; }
    return !!(d.artist && d.title);
  }

  /** Fuer die Druckvorschau: Karten, die allein an Spotify haengen. */
  function audit(cards, withText) {
    if (withText === undefined) { withText = true; }
    var weak = [];
    (cards || []).forEach(function (c, i) {
      var artist = String((c && c.artist) || '').trim();
      var title  = String((c && c.title)  || '').trim();

      if (isrcClean(c && c.isrc)) { return; }
      if (withText && artist && title) { return; }

      weak.push({
        index: i,
        artist: artist,
        title: title,
        reason: withText
          ? 'weder ISRC noch Interpret und Titel — nur über Spotify auffindbar'
          : 'ohne ISRC und ohne Textkennung — nur über Spotify auffindbar'
      });
    });
    return weak;
  }

  var CardId = {
    VERSION: VERSION,
    SEP: SEP,
    MAX_READABLE: MAX_READABLE,
    MAX_ARTIST: MAX_ARTIST,
    MAX_TITLE: MAX_TITLE,
    esc: esc,
    unesc: unesc,
    shorten: shorten,
    isrcValid: isrcValid,
    isrcClean: isrcClean,
    encode: encode,
    decode: decode,
    portable: portable,
    audit: audit
  };

  // Im Browser als window.CardId, unter node als Modul - Letzteres
  // braucht selftest.php, um die Ausgabe gegen PHP zu vergleichen.
  root.CardId = CardId;
  if (typeof module === 'object' && module.exports) { module.exports = CardId; }
}(typeof self !== 'undefined' ? self : this));
