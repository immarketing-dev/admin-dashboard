/* Zeichenfeld fuer die elektronische Unterschrift - ohne Bibliothek.
 *
 * Benutzt im Kundenportal und in documents.php. Erwartet:
 *
 *   <form data-sig-form>
 *     <div class="sig-pad"><canvas class="sig-canvas"></canvas></div>
 *     <button type="button" data-sig-clear>…</button>
 *     <input type="hidden" name="signatur" data-sig-output>
 *     <input … data-sig-required>          (Name, PIN, Zustimmung)
 *     <button type="submit" data-sig-submit>…</button>
 *   </form>
 *
 * Bauweise:
 *  - Pointer Events mit setPointerCapture: Maus, Finger und Stift laufen
 *    durch denselben Code. touch-action:none steht am Canvas (CSS und
 *    Attribut), sonst scrollt oder zoomt das Handy beim Zeichnen.
 *  - Die Striche werden als Punktlisten in Anteilen von Breite und Hoehe
 *    gespeichert (0..1). Dreht jemand das Geraet oder aendert sich die
 *    Breite, wird neu skaliert und alles neu gezeichnet - nichts geht
 *    verloren.
 *  - Glaettung: quadratische Kurven zwischen den Mittelpunkten
 *    benachbarter Punkte. Die Strichstaerke folgt beim Stift dem Druck,
 *    sonst leicht dem Tempo.
 *  - Ausgabe: immer 1000 x 500 Pixel auf weissem Grund, unabhaengig von
 *    Bildschirm und Pixeldichte - der Server erwartet eine feste Groesse.
 */
(function (global) {
    'use strict';

    var AUSGABE_B = 1000;
    var AUSGABE_H = 500;

    // ── Reine Logik (auch in tools/test_signature_pad.js geprueft) ─────
    var Logik = {
        /** Laenge aller Striche, in Anteilen der Breite. */
        pfadLaenge: function (striche, verhaeltnis) {
            var v = verhaeltnis || 2;
            var summe = 0;
            striche.forEach(function (s) {
                for (var i = 1; i < s.length; i++) {
                    var dx = s[i].x - s[i - 1].x;
                    var dy = (s[i].y - s[i - 1].y) / v;
                    summe += Math.sqrt(dx * dx + dy * dy);
                }
            });
            return summe;
        },
        /** Ein Klick oder ein Kratzer ist keine Unterschrift. */
        istLeer: function (striche) {
            return Logik.pfadLaenge(striche) < 0.08;
        },
        /** Bildschirmpunkt -> Anteil im Feld, auf 0..1 begrenzt. */
        normieren: function (x, y, breite, hoehe) {
            var k = function (w) { return Math.min(1, Math.max(0, w)); };
            return { x: k(x / breite), y: k(y / hoehe) };
        },
        /** Strichstaerke in Pixeln fuer eine Feldbreite. */
        breite: function (punkt, feldBreite) {
            var basis = feldBreite * 0.0055;
            var faktor = punkt.p > 0 && punkt.p !== 0.5 ? 0.6 + punkt.p * 0.9 : (punkt.f || 1);
            return Math.max(1, basis * faktor);
        },
        /** Tempo -> Faktor: schnelle Striche werden etwas duenner. */
        tempoFaktor: function (dist, ms) {
            if (!ms) return 1;
            var v = dist / ms;   // Anteile je Millisekunde
            return Math.max(0.65, Math.min(1.25, 1.25 - v * 120));
        }
    };

    /** Zeichnet alle Striche in einen 2D-Kontext der Groesse b x h. */
    function zeichnen(ctx, striche, b, h) {
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        ctx.strokeStyle = '#1b2a4a';
        ctx.fillStyle = '#1b2a4a';
        striche.forEach(function (s) {
            if (s.length === 1) {
                ctx.beginPath();
                ctx.arc(s[0].x * b, s[0].y * h, Logik.breite(s[0], b) / 2, 0, Math.PI * 2);
                ctx.fill();
                return;
            }
            for (var i = 1; i < s.length; i++) {
                var a = s[i - 1], z = s[i];
                var vor = i > 1 ? s[i - 2] : a;
                var m1x = (vor.x + a.x) / 2 * b, m1y = (vor.y + a.y) / 2 * h;
                var m2x = (a.x + z.x) / 2 * b, m2y = (a.y + z.y) / 2 * h;
                ctx.beginPath();
                ctx.lineWidth = (Logik.breite(a, b) + Logik.breite(z, b)) / 2;
                ctx.moveTo(i === 1 ? a.x * b : m1x, i === 1 ? a.y * h : m1y);
                ctx.quadraticCurveTo(a.x * b, a.y * h, m2x, m2y);
                if (i === s.length - 1) ctx.lineTo(z.x * b, z.y * h);
                ctx.stroke();
            }
        });
    }

    function Pad(canvas) {
        this.canvas = canvas;
        this.striche = [];
        this.aktiv = null;
        this.onChange = function () {};
        canvas.style.touchAction = 'none';
        this._binden();
        this.skalieren();
    }

    Pad.prototype.skalieren = function () {
        var r = this.canvas.getBoundingClientRect();
        if (!r.width) return;
        var dpr = global.devicePixelRatio || 1;
        this.canvas.width = Math.round(r.width * dpr);
        this.canvas.height = Math.round(r.height * dpr);
        var ctx = this.canvas.getContext('2d');
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        this.b = r.width;
        this.h = r.height;
        this.neuZeichnen();
    };

    Pad.prototype.neuZeichnen = function () {
        var ctx = this.canvas.getContext('2d');
        ctx.clearRect(0, 0, this.b || 0, this.h || 0);
        zeichnen(ctx, this.striche, this.b, this.h);
    };

    Pad.prototype._punkt = function (e) {
        var r = this.canvas.getBoundingClientRect();
        var p = Logik.normieren(e.clientX - r.left, e.clientY - r.top, r.width, r.height);
        p.p = e.pointerType === 'pen' ? (e.pressure || 0.5) : 0;
        p.t = e.timeStamp || Date.now();
        return p;
    };

    Pad.prototype._binden = function () {
        var self = this, c = this.canvas;
        c.addEventListener('pointerdown', function (e) {
            if (e.button !== undefined && e.button > 0) return;
            e.preventDefault();
            try { c.setPointerCapture(e.pointerId); } catch (x) {}
            self.aktiv = e.pointerId;
            var p = self._punkt(e);
            p.f = 1;
            self.striche.push([p]);
            self.neuZeichnen();
        });
        c.addEventListener('pointermove', function (e) {
            if (self.aktiv !== e.pointerId) return;
            e.preventDefault();
            var strich = self.striche[self.striche.length - 1];
            var ereignisse = e.getCoalescedEvents ? e.getCoalescedEvents() : [e];
            if (!ereignisse.length) ereignisse = [e];
            ereignisse.forEach(function (ev) {
                var p = self._punkt(ev);
                var letzter = strich[strich.length - 1];
                var dist = Math.hypot(p.x - letzter.x, p.y - letzter.y);
                if (dist < 0.002) return;
                p.f = (letzter.f || 1) * 0.7 + Logik.tempoFaktor(dist, p.t - letzter.t) * 0.3;
                strich.push(p);
            });
            self.neuZeichnen();
        });
        var ende = function (e) {
            if (self.aktiv !== e.pointerId) return;
            self.aktiv = null;
            try { c.releasePointerCapture(e.pointerId); } catch (x) {}
            self.onChange();
        };
        c.addEventListener('pointerup', ende);
        c.addEventListener('pointercancel', ende);
        c.addEventListener('lostpointercapture', ende);
    };

    Pad.prototype.leeren = function () {
        this.striche = [];
        this.neuZeichnen();
        this.onChange();
    };

    Pad.prototype.istLeer = function () {
        return Logik.istLeer(this.striche);
    };

    /** PNG als Data-URL, feste Groesse, weisser Grund. */
    Pad.prototype.alsPng = function () {
        var c = document.createElement('canvas');
        c.width = AUSGABE_B;
        c.height = AUSGABE_H;
        var ctx = c.getContext('2d');
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, AUSGABE_B, AUSGABE_H);
        zeichnen(ctx, this.striche, AUSGABE_B, AUSGABE_H);
        return c.toDataURL('image/png');
    };

    /** Verdrahtet ein Formular mit Zeichenfeld. */
    function formular(form) {
        var canvas = form.querySelector('.sig-canvas');
        if (!canvas || canvas._pad) return;
        var pad = new Pad(canvas);
        canvas._pad = pad;
        var ausgabe = form.querySelector('[data-sig-output]');
        var knopf = form.querySelector('[data-sig-submit]');
        var pflicht = form.querySelectorAll('[data-sig-required]');
        var leerHinweis = form.querySelector('[data-sig-empty]');

        function pruefen() {
            var ok = !pad.istLeer();
            if (leerHinweis) leerHinweis.hidden = !pad.istLeer();
            pflicht.forEach(function (f) {
                if (f.type === 'checkbox') ok = ok && f.checked;
                else ok = ok && f.value.trim().length >= (parseInt(f.getAttribute('data-sig-min') || '1', 10));
            });
            if (knopf) knopf.disabled = !ok;
            return ok;
        }
        pad.onChange = pruefen;
        pflicht.forEach(function (f) {
            f.addEventListener('input', pruefen);
            f.addEventListener('change', pruefen);
        });

        var leeren = form.querySelector('[data-sig-clear]');
        if (leeren) leeren.addEventListener('click', function () { pad.leeren(); });

        // Bildschirmtastatur: das fokussierte Feld sichtbar halten.
        form.querySelectorAll('input[type=text], input[type=password]').forEach(function (f) {
            f.addEventListener('focus', function () {
                setTimeout(function () { f.scrollIntoView({ block: 'center', behavior: 'smooth' }); }, 300);
            });
        });

        form.addEventListener('submit', function (e) {
            if (!pruefen()) { e.preventDefault(); return; }
            if (ausgabe) ausgabe.value = pad.alsPng();
            if (knopf) { knopf.disabled = true; }
        });

        // Neu skalieren, ohne die Zeichnung zu verlieren.
        var neu = function () { pad.skalieren(); };
        if (global.ResizeObserver) new ResizeObserver(neu).observe(canvas);
        global.addEventListener('resize', neu);
        global.addEventListener('orientationchange', function () { setTimeout(neu, 250); });
        // Im Modal hat das Feld erst nach dem Oeffnen eine Groesse.
        var modal = form.closest('.modal');
        if (modal) modal.addEventListener('shown.bs.modal', neu);
        pruefen();
    }

    global.SignaturPad = { Pad: Pad, Logik: Logik, formular: formular, zeichnen: zeichnen };

    if (typeof document !== 'undefined') {
        var start = function () {
            document.querySelectorAll('form[data-sig-form]').forEach(formular);
        };
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
        else start();
    }
    if (typeof module !== 'undefined' && module.exports) module.exports = global.SignaturPad;
})(typeof window !== 'undefined' ? window : globalThis);
