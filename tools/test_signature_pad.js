/*
 * Test fuer die Logik des Zeichenfelds (assets/js/signature_pad.js).
 * Aufruf: node tools/test_signature_pad.js   (oder ueber tools/test_signature_pad.php)
 *
 * Ohne Browser: Canvas, 2D-Kontext und Pointer-Ereignisse sind kleine
 * Attrappen. Geprueft wird, was auf dem Smartphone zaehlt - die Zeichnung
 * ueberlebt ein Drehen des Geraets (Punkte sind relativ gespeichert),
 * ein Antippen gilt nicht als Unterschrift, der Strich ist geglaettet,
 * und der Stift-Druck wirkt auf die Strichstaerke.
 */
'use strict';
var path = require('path');
var SP = require(path.join(__dirname, '..', 'assets', 'js', 'signature_pad.js'));

var checks = [];
function pruefe(name, ok) { checks.push([name, !!ok]); }

// ── Attrappen ────────────────────────────────────────────────────────
function kontext() {
    var aufrufe = [];
    var ctx = { aufrufe: aufrufe };
    ['beginPath', 'arc', 'fill', 'moveTo', 'quadraticCurveTo', 'lineTo', 'stroke', 'clearRect', 'setTransform', 'fillRect']
        .forEach(function (n) { ctx[n] = function () { aufrufe.push([n].concat([].slice.call(arguments))); }; });
    return ctx;
}
function leinwand(b, h) {
    var handler = {};
    var ctx = kontext();
    return {
        style: {}, width: 0, height: 0, ctx: ctx, groesse: { b: b, h: h },
        addEventListener: function (t, f) { handler[t] = f; },
        feuern: function (t, e) { handler[t](e); },
        getBoundingClientRect: function () { return { left: 0, top: 0, width: this.groesse.b, height: this.groesse.h }; },
        getContext: function () { return ctx; },
        setPointerCapture: function (id) { this.gefangen = id; },
        releasePointerCapture: function () { this.gefangen = null; }
    };
}
function ereignis(x, y, t, typ, druck) {
    return { clientX: x, clientY: y, timeStamp: t, pointerId: 7, pointerType: typ || 'touch', pressure: druck || 0,
             button: 0, preventDefault: function () { this.verhindert = true; } };
}
function strich(c, punkte, typ, druck) {
    c.feuern('pointerdown', ereignis(punkte[0][0], punkte[0][1], 0, typ, druck));
    for (var i = 1; i < punkte.length; i++) c.feuern('pointermove', ereignis(punkte[i][0], punkte[i][1], i * 16, typ, druck));
    c.feuern('pointerup', ereignis(0, 0, 999, typ));
}

// ── Reine Logik ──────────────────────────────────────────────────────
var L = SP.Logik;
var n = L.normieren(150, 50, 300, 150);
pruefe('normieren: Anteile der Feldgroesse', n.x === 0.5 && Math.abs(n.y - 1 / 3) < 1e-9);
var r = L.normieren(-20, 400, 300, 150);
pruefe('normieren: ausserhalb wird auf den Rand begrenzt', r.x === 0 && r.y === 1);
pruefe('leeres Feld ist leer', L.istLeer([]));
pruefe('ein Antippen ist keine Unterschrift', L.istLeer([[{ x: 0.5, y: 0.5 }]]));
pruefe('ein kurzer Kratzer ist keine Unterschrift', L.istLeer([[{ x: 0.5, y: 0.5 }, { x: 0.52, y: 0.5 }]]));
pruefe('ein richtiger Strich zaehlt', !L.istLeer([[{ x: 0.1, y: 0.5 }, { x: 0.3, y: 0.4 }, { x: 0.5, y: 0.6 }]]));
pruefe('Stift: mehr Druck, dickerer Strich', L.breite({ p: 0.9 }, 600) > L.breite({ p: 0.2 }, 600));
pruefe('Strichstaerke waechst mit der Feldbreite', L.breite({ f: 1 }, 1000) > L.breite({ f: 1 }, 300));
pruefe('Strich mindestens 1 px', L.breite({ f: 0.1 }, 10) === 1);
pruefe('schnell ist duenner als langsam', L.tempoFaktor(0.05, 5) < L.tempoFaktor(0.001, 50));
pruefe('Tempofaktor begrenzt', L.tempoFaktor(10, 1) >= 0.65 && L.tempoFaktor(0, 10) <= 1.25);

// ── Pad mit Attrappen ────────────────────────────────────────────────
globalThis.devicePixelRatio = 2;
var c = leinwand(300, 150);
var pad = new SP.Pad(c);
pruefe('Canvas bekommt touch-action:none', c.style.touchAction === 'none');
pruefe('HiDPI: Pixelpuffer = CSS-Groesse x devicePixelRatio', c.width === 600 && c.height === 300);

var aenderungen = 0;
pad.onChange = function () { aenderungen++; };
c.feuern('pointerdown', ereignis(150, 75, 0));
pruefe('Pointer wird eingefangen (setPointerCapture)', c.gefangen === 7);
c.feuern('pointerup', ereignis(150, 75, 10));
pruefe('nach Antippen: istLeer', pad.istLeer());

strich(c, [[30, 75], [60, 50], [90, 100], [120, 40], [150, 110], [180, 60], [210, 90]]);
pruefe('nach einem Strich: nicht leer', !pad.istLeer());
pruefe('onChange nach jedem Strich', aenderungen === 2);
pruefe('Punkte relativ gespeichert', pad.striche[1].every(function (p) { return p.x >= 0 && p.x <= 1 && p.y >= 0 && p.y <= 1; }));
var quad = c.ctx.aufrufe.filter(function (a) { return a[0] === 'quadraticCurveTo'; }).length;
pruefe('Strich wird mit Quadratkurven geglaettet', quad > 0);

// Drehen: das Feld wird breiter - die Zeichnung bleibt erhalten und
// wird in der neuen Groesse neu gezeichnet.
var vorher = JSON.stringify(pad.striche);
c.groesse = { b: 600, h: 300 };
c.ctx.aufrufe.length = 0;
pad.skalieren();
pruefe('Drehen: Striche unveraendert', JSON.stringify(pad.striche) === vorher);
pruefe('Drehen: Puffer neu bemessen', c.width === 1200 && c.height === 600);
var erster = c.ctx.aufrufe.filter(function (a) { return a[0] === 'moveTo'; })[0];
pruefe('Drehen: in neuer Groesse neu gezeichnet', erster && Math.abs(erster[1] - 60) < 1e-6 && Math.abs(erster[2] - 150) < 1e-6);

// Stift mit Druck
var c2 = leinwand(300, 150);
var pad2 = new SP.Pad(c2);
strich(c2, [[30, 75], [90, 80], [150, 70]], 'pen', 0.8);
pruefe('Stift: Druck wird gespeichert', pad2.striche[0][1].p === 0.8);

// Zweiter Finger waehrend des Zeichnens wird ignoriert.
var c3 = leinwand(300, 150);
var pad3 = new SP.Pad(c3);
c3.feuern('pointerdown', ereignis(30, 75, 0));
var fremd = ereignis(200, 20, 5); fremd.pointerId = 9;
c3.feuern('pointermove', fremd);
pruefe('fremder Pointer stoert den Strich nicht', pad3.striche[0].length === 1);

pad.leeren();
pruefe('Leeren', pad.istLeer() && pad.striche.length === 0);

// ── Ergebnis ─────────────────────────────────────────────────────────
var fehler = 0;
checks.forEach(function (c) {
    console.log((c[1] ? 'PASS' : 'FAIL') + '  ' + c[0]);
    if (!c[1]) fehler = 1;
});
console.log(fehler ? 'FEHLGESCHLAGEN.' : 'OK: ' + checks.length + ' Pruefungen bestanden.');
process.exit(fehler);
