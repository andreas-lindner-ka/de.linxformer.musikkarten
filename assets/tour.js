/**
 * tour.js - kurze Einführungs-Sprechblasen pro Tab.
 *
 * Kein Vollbild-Overlay, kein Scroll-Lock: eine einzelne Sprechblase
 * folgt dem jeweiligen Zielelement, mit "weiter"/"überspringen".
 * Wird automatisch beim ersten Öffnen eines Tabs gezeigt (Merker in
 * localStorage), danach nur noch über den "?"-Knopf im Header.
 *
 * Absichtlich ohne eigene Tastatur-Shortcuts ausser Escape: der
 * Testen-Tab belegt Pfeiltasten, Enter und Ziffern bereits fest
 * (siehe deck.js, globaler keydown-Listener), da soll nichts
 * kollidieren.
 */
(function (root) {
  'use strict';

  var KEY = 'hitster.tour.seen.v1';

  var STEPS = {
    build: [
      { sel: '#input', text: 'Hier kommt ein Spotify-Playlist-Link oder einzelne '
        + 'Track-Links rein, eine Zeile pro Link.' },
      { sel: '#loadBtn', text: 'Liest die Titel ein und legt sie im Deck ab — '
        + 'mehrfaches Einlesen ergänzt, statt zu ersetzen.' },
      { sel: '#saveFile', text: 'Das Deck lebt nur in diesem Browser. Vor einem '
        + 'Browserwechsel oder -putz hier als Datei sichern.' }
    ],
    check: [
      { sel: '#runBtn', text: 'Gleicht jeden Titel gegen mehrere Quellen ab und '
        + 'ermittelt das Erscheinungsjahr der Originalaufnahme.' },
      { sel: '#filters', text: 'Blendet nur die Karten ein, die noch einen Blick '
        + 'brauchen — praktisch bei großen Decks.' }
    ],
    test: [
      { sel: '#testCard', text: 'Jede druckbare Karte einzeln mit dem Handy '
        + 'scannen und mit Interpret, Titel und Jahr vergleichen.' },
      { sel: '#testChips', text: 'Fällt etwas auf, hier die Fehlerart '
        + 'markieren — landet unten in der Zusammenfassung.' }
    ],
    print: [
      { sel: '#qrText', text: 'Am besten angehakt lassen: dann bleibt eine Karte '
        + 'auch auffindbar, wenn der Titel bei Spotify verschwindet.' },
      { sel: '#printBtn', text: 'Öffnet den Druckdialog direkt — vorher '
        + 'Skalierung auf 100 % und Wendung über die lange Kante prüfen.' }
    ],
    play: [
      { sel: '#scanBtn', text: 'Startet die Kamera zum Scannen einer Karte — '
        + 'braucht HTTPS und einmalig die Erlaubnis des Browsers.' },
      { sel: '#manualBtn', text: 'Für den Fall, dass eine Kamera fehlt oder der '
        + 'Code nicht lesbar ist: Nummer von Hand eintippen.' }
    ]
  };

  var seen = {};
  try { seen = JSON.parse(localStorage.getItem(KEY) || '{}'); } catch (e) { seen = {}; }

  function markSeen(view) {
    seen[view] = true;
    try { localStorage.setItem(KEY, JSON.stringify(seen)); } catch (e) { /* egal */ }
  }

  var bubble = null;
  var active = null; // { view, i }

  function close() {
    if (bubble) { bubble.remove(); bubble = null; }
    document.removeEventListener('keydown', onKey);
    active = null;
  }

  function onKey(e) {
    if (e.key === 'Escape') { close(); }
  }

  function place(el) {
    if (!bubble || !el) { return; }
    var r = el.getBoundingClientRect();
    var top = r.bottom + window.scrollY + 8;
    var left = Math.max(8, Math.min(r.left + window.scrollX,
      window.scrollX + document.documentElement.clientWidth - bubble.offsetWidth - 8));
    // Passt nicht mehr unter das Element (z. B. ganz unten im Viewport)?
    // Dann drüber zeigen statt abgeschnitten am unteren Rand zu kleben.
    if (r.bottom + 140 > window.innerHeight && r.top > 140) {
      top = r.top + window.scrollY - bubble.offsetHeight - 8;
    }
    bubble.style.top = top + 'px';
    bubble.style.left = left + 'px';
  }

  function step(view, i) {
    var list = STEPS[view];
    if (!list || i >= list.length) { close(); markSeen(view); return; }
    var s = list[i];
    var el = document.querySelector(s.sel);
    if (!el || el.offsetParent === null) { step(view, i + 1); return; } // versteckt -> überspringen

    if (!bubble) {
      bubble = document.createElement('div');
      bubble.className = 'tour-bubble no-print';
      document.body.appendChild(bubble);
      document.addEventListener('keydown', onKey);
    }
    bubble.innerHTML = '';

    var txt = document.createElement('p');
    txt.textContent = s.text;
    bubble.appendChild(txt);

    var row = document.createElement('div');
    row.className = 'tour-bubble__row';

    var skip = document.createElement('button');
    skip.type = 'button';
    skip.className = 'btn btn--ghost btn--s';
    skip.textContent = 'überspringen';
    skip.addEventListener('click', function () { markSeen(view); close(); });
    row.appendChild(skip);

    var next = document.createElement('button');
    next.type = 'button';
    next.className = 'btn btn--s';
    next.textContent = (i + 1 < list.length) ? 'weiter' : 'fertig';
    next.addEventListener('click', function () { step(view, i + 1); });
    row.appendChild(next);

    bubble.appendChild(row);
    active = { view: view, i: i };
    place(el);
  }

  var Tour = {
    /** Beim Öffnen eines Tabs: nur zeigen, wenn dieser Tab noch nie eine Tour hatte. */
    onView: function (view) {
      if (seen[view]) { return; }
      if (!STEPS[view]) { return; }
      close();
      step(view, 0);
    },
    /** Über den "?"-Knopf: immer zeigen, egal ob schon gesehen. */
    replay: function (view) {
      if (!STEPS[view]) { return; }
      close();
      step(view, 0);
    }
  };

  window.addEventListener('resize', function () {
    if (active) {
      var s = STEPS[active.view][active.i];
      var el = s && document.querySelector(s.sel);
      if (el) { place(el); }
    }
  });

  root.Tour = Tour;
}(window));
