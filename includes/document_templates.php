<?php
/**
 * Eingebaute Dokumentvorlagen.
 *
 * Neutrale Muster auf Deutsch - KEINE Rechtsberatung. Die Oberflaeche
 * sagt das bei jeder Auswahl dazu. Eigene Vorlagen liegen in der Tabelle
 * document_templates; diese hier wandern mit dem Code und werden mit
 * jeder Version gepflegt.
 *
 * Jede Vorlage enthaelt eine Klausel, mit der die Parteien die Textform
 * und die elektronische Unterzeichnung vereinbaren: eine einfache
 * elektronische Signatur ersetzt die gesetzliche Schriftform (§ 126 BGB)
 * nicht, und wer sich auf sie stuetzen will, sollte das ausdruecklich
 * im Vertrag stehen haben.
 *
 * Platzhalter:
 *   automatisch  kunde, kunde_name, kunde_firma, kunde_ansprechpartner,
 *                kunde_adresse, firma,
 *                firma_adresse, datum, dokument_nr, projekt, titel
 *   von Hand     alles andere ({{zweck}}, {{laufzeit_jahre}} ...) -
 *                documents.php fragt die Werte vor dem Sperren ab
 *
 * Wahlabschnitte stehen als [[name]] … [[/name]] und werden beim Anlegen
 * aufgeloest (doc_vorlage_optionen_anwenden()).
 */

require_once __DIR__ . '/i18n.php';

/** Der gemeinsame Kopf mit beiden Parteien. */
function dok_vorlage_parteien(string $wir, string $sie): string
{
    return "zwischen\n\n"
        . "**{{firma}}**\n{{firma_adresse}}\n– nachfolgend „{$wir}“ –\n\n"
        . "und\n\n"
        . "**{{kunde}}**\n{{kunde_ansprechpartner}}\n{{kunde_adresse}}\n– nachfolgend „{$sie}“ –\n\n";
}

/** Die Klausel zur elektronischen Unterzeichnung - in jeder Vorlage gleich. */
function dok_vorlage_form_klausel(): string
{
    return "## Form und elektronische Unterzeichnung\n\n"
        . "1. Die Parteien vereinbaren, dass dieser Vertrag in Textform (§ 126b BGB) geschlossen werden kann. Eine eigenhändige Unterschrift ist nicht erforderlich.\n"
        . "2. Die Unterzeichnung erfolgt elektronisch über das Kundenportal von {{firma}} durch Eingabe des Namens, eine gezeichnete Unterschrift und eine ausdrückliche Zustimmungserklärung. Die Parteien erkennen diese Form der Unterzeichnung als verbindlich an.\n"
        . "3. Zu jeder Unterzeichnung werden Zeitpunkt, IP-Adresse, eingesetztes Programm (User-Agent) und der SHA-256-Hashwert des Dokuments protokolliert. Das Signaturprotokoll ist Bestandteil dieses Vertrags.\n"
        . "4. Änderungen und Ergänzungen dieses Vertrags bedürfen ebenfalls mindestens der Textform.\n\n";
}

/** Gemeinsame Schlussbestimmungen. */
function dok_vorlage_schluss(): string
{
    return "## Schlussbestimmungen\n\n"
        . "1. Es gilt das Recht der Bundesrepublik Deutschland unter Ausschluss des UN-Kaufrechts.\n"
        . "2. Ist der Vertragspartner Kaufmann, juristische Person des öffentlichen Rechts oder öffentlich-rechtliches Sondervermögen, ist ausschließlicher Gerichtsstand {{gerichtsstand}}.\n"
        . "3. Sollte eine Bestimmung dieses Vertrags unwirksam sein oder werden, bleibt die Wirksamkeit der übrigen Bestimmungen unberührt. An die Stelle der unwirksamen Bestimmung tritt die gesetzliche Regelung.\n\n"
        . "Dokument {{dokument_nr}} vom {{datum}}. Die Signaturseite ist Bestandteil dieses Dokuments.\n";
}

/**
 * Alle eingebauten Vorlagen.
 *
 * @return array<string, array{name: string, art: string, beschreibung: string, optionen: array<string,string>, felder: array<string,string>, text: string}>
 *   felder: Platzhalter, die von Hand auszufuellen sind, mit Beschriftung
 */
function dok_vorlagen_eingebaut(): array
{
    $form = dok_vorlage_form_klausel();
    $schluss = dok_vorlage_schluss();

    return [
        // ── Gegenseitige NDA ────────────────────────────────────────
        'nda_mutual' => [
            'name'         => t('Geheimhaltungsvereinbarung, gegenseitig (NDA)'),
            'art'          => 'nda',
            'beschreibung' => t('Beide Seiten tauschen vertrauliche Informationen aus und verpflichten sich gleichermaßen.'),
            'optionen'     => ['vertragsstrafe' => t('Vertragsstrafe aufnehmen')],
            'felder'       => [
                'zweck'                     => t('Zweck des Informationsaustauschs'),
                'laufzeit_jahre'            => t('Laufzeit in Jahren'),
                'nachwirkung_jahre'         => t('Nachwirkung nach Vertragsende in Jahren'),
                'vertragsstrafe_hoechstbetrag' => t('Höchstbetrag der Vertragsstrafe in EUR'),
                'gerichtsstand'             => t('Gerichtsstand (Ort)'),
            ],
            'text' => "# Gegenseitige Geheimhaltungsvereinbarung\n\n"
                . dok_vorlage_parteien('{{firma}}', 'Vertragspartner')
                . "– beide gemeinsam „Parteien“, einzeln „Partei“ –\n\n"
                . "## Präambel\n\n"
                . "Die Parteien beabsichtigen, im Zusammenhang mit {{zweck}} (nachfolgend „Zweck“) vertrauliche Informationen auszutauschen. Diese Vereinbarung regelt den Umgang mit diesen Informationen. Jede Partei kann dabei offenlegende und empfangende Partei sein.\n\n"
                . "## Vertrauliche Informationen\n\n"
                . "1. Vertrauliche Informationen sind alle Informationen, gleich in welcher Form (schriftlich, elektronisch, mündlich, als Muster oder Zugang zu Systemen), die eine Partei der anderen im Zusammenhang mit dem Zweck zugänglich macht. Dazu gehören insbesondere technische und kaufmännische Informationen, Know-how, Konzepte, Entwürfe, Quellcode, Zugangsdaten, Kunden-, Preis- und Vertragsdaten sowie Geschäftsgeheimnisse im Sinne des Gesetzes zum Schutz von Geschäftsgeheimnissen (GeschGehG).\n"
                . "2. Auf eine Kennzeichnung als „vertraulich“ kommt es nicht an, wenn sich die Vertraulichkeit aus der Natur der Information oder den Umständen ergibt.\n\n"
                . "## Ausnahmen\n\n"
                . "Die Pflichten aus dieser Vereinbarung gelten nicht für Informationen, die nachweislich\n\n"
                . "- zum Zeitpunkt der Offenlegung allgemein bekannt sind oder später ohne Verstoß gegen diese Vereinbarung allgemein bekannt werden,\n"
                . "- der empfangenden Partei vor der Offenlegung bereits rechtmäßig bekannt waren,\n"
                . "- von der empfangenden Partei unabhängig und ohne Nutzung der vertraulichen Informationen entwickelt wurden,\n"
                . "- der empfangenden Partei von einem Dritten ohne Verletzung einer Geheimhaltungspflicht rechtmäßig überlassen wurden oder\n"
                . "- von der offenlegenden Partei mindestens in Textform zur Weitergabe freigegeben wurden.\n\n"
                . "Ist eine Partei aufgrund Gesetzes, behördlicher oder gerichtlicher Anordnung zur Offenlegung verpflichtet, darf sie die Informationen im erforderlichen Umfang offenlegen. Sie informiert die andere Partei vorher, soweit rechtlich zulässig, damit diese Schutzmaßnahmen ergreifen kann.\n\n"
                . "## Pflichten der empfangenden Partei\n\n"
                . "1. Die empfangende Partei behandelt vertrauliche Informationen streng vertraulich und verwendet sie ausschließlich für den Zweck.\n"
                . "2. Sie trifft angemessene Geheimhaltungsmaßnahmen im Sinne von § 2 Nr. 1 lit. b GeschGehG, mindestens aber die Sorgfalt, die sie für eigene vertrauliche Informationen gleicher Art anwendet.\n"
                . "3. Sie macht vertrauliche Informationen nur solchen Mitarbeitern, Organen und Beratern zugänglich, die sie für den Zweck benötigen und ihrerseits mindestens in gleichem Umfang zur Vertraulichkeit verpflichtet sind. Berufsgeheimnisträger gelten als verpflichtet.\n"
                . "4. Vertrauliche Informationen dürfen weder nachgebaut noch durch Rückwärtsanalyse (Reverse Engineering) untersucht werden, soweit dies nicht für den Zweck vereinbart ist.\n"
                . "5. Erfährt eine Partei von einem Verlust oder einer unbefugten Offenlegung vertraulicher Informationen, informiert sie die andere Partei unverzüglich.\n\n"
                . "## Rückgabe und Löschung\n\n"
                . "Auf Verlangen der offenlegenden Partei, spätestens bei Ende dieser Vereinbarung, gibt die empfangende Partei vertrauliche Informationen zurück oder löscht sie und bestätigt dies in Textform. Ausgenommen sind Kopien, die aufgrund gesetzlicher Aufbewahrungspflichten aufbewahrt werden müssen, und Kopien in automatischen Datensicherungen. Für sie gelten die Pflichten dieser Vereinbarung fort.\n\n"
                . "## Keine weiteren Rechte\n\n"
                . "1. Durch die Offenlegung werden keine Eigentums-, Nutzungs- oder Schutzrechte an den vertraulichen Informationen übertragen oder eingeräumt.\n"
                . "2. Vertrauliche Informationen werden ohne Gewähr für Richtigkeit und Vollständigkeit überlassen; die Haftung für Vorsatz und Arglist bleibt unberührt.\n"
                . "3. Diese Vereinbarung verpflichtet keine Partei zum Abschluss weiterer Verträge.\n\n"
                . "## Datenschutz\n\n"
                . "Soweit vertrauliche Informationen personenbezogene Daten enthalten, beachten die Parteien die geltenden Datenschutzvorschriften, insbesondere die DSGVO. Erfolgt eine Verarbeitung im Auftrag, schließen die Parteien hierfür eine gesonderte Vereinbarung nach Art. 28 DSGVO.\n\n"
                . "[[vertragsstrafe]]\n## Vertragsstrafe\n\n"
                . "Verstößt eine Partei schuldhaft gegen eine Pflicht aus dieser Vereinbarung, zahlt sie der anderen Partei für jeden Fall der Zuwiderhandlung eine angemessene Vertragsstrafe. Deren Höhe bestimmt die verletzte Partei nach billigem Ermessen; sie kann im Streitfall vom zuständigen Gericht überprüft werden und beträgt höchstens {{vertragsstrafe_hoechstbetrag}} EUR je Verstoß. Weitergehende Ansprüche, insbesondere auf Schadensersatz und Unterlassung, bleiben unberührt; eine verwirkte Vertragsstrafe wird auf einen Schadensersatz angerechnet.\n\n"
                . "[[/vertragsstrafe]]\n"
                . "## Laufzeit\n\n"
                . "1. Diese Vereinbarung tritt mit der Unterzeichnung durch beide Parteien in Kraft und läuft {{laufzeit_jahre}} Jahre. Sie kann von jeder Partei mit einer Frist von drei Monaten in Textform gekündigt werden.\n"
                . "2. Die Pflichten zur Vertraulichkeit gelten nach dem Ende der Vereinbarung für weitere {{nachwirkung_jahre}} Jahre fort. Für Geschäftsgeheimnisse gelten sie, solange diese Geschäftsgeheimnisse sind.\n\n"
                . $form . $schluss,
        ],

        // ── Einseitige NDA: der Kunde legt offen, wir verpflichten uns ──
        'nda_oneway' => [
            'name'         => t('Geheimhaltungsvereinbarung, einseitig – wir verpflichten uns (NDA)'),
            'art'          => 'nda',
            'beschreibung' => t('Der Kunde gibt Informationen preis, nur Ihre Seite verpflichtet sich zur Vertraulichkeit.'),
            'optionen'     => ['vertragsstrafe' => t('Vertragsstrafe aufnehmen')],
            'felder'       => [
                'zweck'                     => t('Zweck des Informationsaustauschs'),
                'nachwirkung_jahre'         => t('Nachwirkung nach Vertragsende in Jahren'),
                'vertragsstrafe_hoechstbetrag' => t('Höchstbetrag der Vertragsstrafe in EUR'),
                'gerichtsstand'             => t('Gerichtsstand (Ort)'),
            ],
            'text' => "# Vertraulichkeitsvereinbarung\n\n"
                . dok_vorlage_parteien('Auftragnehmer', 'Auftraggeber')
                . "## Präambel\n\n"
                . "Der Auftraggeber beabsichtigt, dem Auftragnehmer im Zusammenhang mit {{zweck}} (nachfolgend „Zweck“) vertrauliche Informationen zugänglich zu machen. Der Auftragnehmer verpflichtet sich, diese Informationen nach Maßgabe dieser Vereinbarung zu schützen. Eine Verpflichtung des Auftraggebers wird durch diese Vereinbarung nicht begründet.\n\n"
                . "## Vertrauliche Informationen\n\n"
                . "1. Vertrauliche Informationen sind alle Informationen, gleich in welcher Form, die der Auftraggeber oder in seinem Auftrag handelnde Personen dem Auftragnehmer im Zusammenhang mit dem Zweck zugänglich machen oder von denen der Auftragnehmer bei dessen Durchführung Kenntnis erlangt – insbesondere Geschäfts- und Betriebsgeheimnisse, Kunden-, Lieferanten- und Mitarbeiterdaten, Preise, Strategien, Quellcode, Systemarchitekturen und Zugangsdaten.\n"
                . "2. Auf eine Kennzeichnung als „vertraulich“ kommt es nicht an.\n\n"
                . "## Ausnahmen\n\n"
                . "Die Pflichten gelten nicht für Informationen, die nachweislich allgemein bekannt sind oder ohne Verstoß gegen diese Vereinbarung allgemein bekannt werden, die dem Auftragnehmer vorher rechtmäßig bekannt waren oder von einem berechtigten Dritten ohne Geheimhaltungspflicht überlassen wurden, oder die der Auftraggeber mindestens in Textform freigegeben hat. Gesetzliche, behördliche oder gerichtliche Offenlegungspflichten bleiben unberührt; der Auftragnehmer informiert den Auftraggeber darüber vorab, soweit zulässig.\n\n"
                . "## Pflichten des Auftragnehmers\n\n"
                . "1. Der Auftragnehmer behandelt vertrauliche Informationen streng vertraulich, verwendet sie ausschließlich für den Zweck und gibt sie nicht an Dritte weiter.\n"
                . "2. Er schützt sie durch angemessene technische und organisatorische Maßnahmen gegen unbefugten Zugriff, insbesondere durch Zugriffsbeschränkungen, verschlüsselte Übertragung und sichere Aufbewahrung von Zugangsdaten.\n"
                . "3. Er macht vertrauliche Informationen nur Mitarbeitern und Subunternehmern zugänglich, die sie für den Zweck benötigen und vorher mindestens in gleichem Umfang zur Vertraulichkeit verpflichtet wurden. Für deren Verhalten haftet er wie für eigenes.\n"
                . "4. Er informiert den Auftraggeber unverzüglich über jeden Verdacht auf Verlust oder unbefugte Offenlegung vertraulicher Informationen.\n\n"
                . "## Rückgabe und Löschung\n\n"
                . "Auf Verlangen des Auftraggebers, spätestens nach Abschluss des Zwecks, gibt der Auftragnehmer alle vertraulichen Informationen samt Kopien zurück oder löscht sie dauerhaft und bestätigt dies in Textform. Gesetzliche Aufbewahrungspflichten und automatische Datensicherungen bleiben unberührt; insoweit gilt diese Vereinbarung fort.\n\n"
                . "## Keine weiteren Rechte\n\n"
                . "Der Auftragnehmer erwirbt an den vertraulichen Informationen keinerlei Rechte. Diese Vereinbarung verpflichtet den Auftraggeber weder zur Offenlegung bestimmter Informationen noch zum Abschluss weiterer Verträge.\n\n"
                . "## Datenschutz\n\n"
                . "Soweit der Auftragnehmer personenbezogene Daten im Auftrag verarbeitet, schließen die Parteien hierfür eine gesonderte Vereinbarung nach Art. 28 DSGVO.\n\n"
                . "[[vertragsstrafe]]\n## Vertragsstrafe\n\n"
                . "Für jeden Fall eines schuldhaften Verstoßes gegen diese Vereinbarung zahlt der Auftragnehmer dem Auftraggeber eine angemessene Vertragsstrafe, deren Höhe der Auftraggeber nach billigem Ermessen bestimmt und die im Streitfall vom zuständigen Gericht überprüft werden kann. Sie beträgt höchstens {{vertragsstrafe_hoechstbetrag}} EUR je Verstoß. Weitergehende Ansprüche bleiben unberührt; die Vertragsstrafe wird auf einen Schadensersatz angerechnet.\n\n"
                . "[[/vertragsstrafe]]\n"
                . "## Laufzeit\n\n"
                . "Diese Vereinbarung tritt mit der Unterzeichnung in Kraft und gilt auf unbestimmte Zeit. Die Pflichten zur Vertraulichkeit bestehen auch nach Abschluss des Zwecks oder Ende der Zusammenarbeit für weitere {{nachwirkung_jahre}} Jahre fort; für Geschäftsgeheimnisse, solange diese Geschäftsgeheimnisse sind.\n\n"
                . $form . $schluss,
        ],

        // ── Einseitige NDA fuer Bild- und Grafikauftraege ───────────
        // Wortlaut vom Inhaber vorgegeben (Projektunterlagen und
        // Bildmaterial, Portfolio-Verbot, Loeschung, 3 Jahre). Abschnitt 7
        // ergaenzt die Form-Klausel, auf die sich die elektronische
        // Unterzeichnung stuetzt. Projektbezug in Abschnitt 1 vor dem
        // Sperren im Editor anpassen.
        'nda_bildmaterial' => [
            'name'         => t('Geheimhaltungsvereinbarung, einseitig – Konzept- und Bildmaterial (NDA)'),
            'art'          => 'nda',
            'beschreibung' => t('Sie verpflichten sich gegenüber der Auftraggeberin: kein Portfolio, nur für Angebot und Auftrag, Löschung nach Projektende, 3 Jahre Nachwirkung. Abschnitt 1 vor dem Sperren an das Projekt anpassen.'),
            'optionen'     => [],
            'felder'       => [],
            'text' => "# Geheimhaltungsvereinbarung\n\n"
                . dok_vorlage_parteien('Auftragnehmer', 'Auftraggeberin')
                . "## 1. Gegenstand der Vereinbarung\n\n"
                . "Die Auftraggeberin plant die Entwicklung einer Webanwendung zur Darstellung von Pflegebedürftigkeit und Hilfebedarf. Im Rahmen der Anbahnung und Durchführung eines Auftrags zur Bildbearbeitung und -erstellung überlässt die Auftraggeberin dem Auftragnehmer Konzeptbeschreibungen, Texte sowie Bildmaterial (nachfolgend „Vertrauliche Informationen“).\n\n"
                . "## 2. Geheimhaltungspflicht\n\n"
                . "Der Auftragnehmer verpflichtet sich, alle ihm zugänglich gemachten Vertraulichen Informationen streng vertraulich zu behandeln. Er wird diese insbesondere:\n\n"
                . "- nicht ohne vorherige schriftliche Zustimmung der Auftraggeberin an Dritte weitergeben, veröffentlichen oder anderweitig zugänglich machen (auch nicht zu eigenen Referenzzwecken oder im eigenen Portfolio),\n"
                . "- ausschließlich für die Angebotserstellung sowie die vereinbarte Bearbeitung und Erstellung der Grafiken für die Auftraggeberin verwenden.\n\n"
                . "## 3. Ausnahmen\n\n"
                . "Die Geheimhaltungspflicht gilt nicht für Informationen, die nachweislich bereits vor der Übermittlung öffentlich bekannt waren oder ohne Verschulden des Auftragnehmers öffentlich bekannt werden.\n\n"
                . "## 4. Rückgabe und Löschung\n\n"
                . "Auf Verlangen der Auftraggeberin, spätestens jedoch nach Abschluss des Projekts oder falls kein Auftrag zustande kommt, wird der Auftragnehmer sämtliche überlassenen Dateien sowie alle daraus erstellten Entwürfe und Kopien unverzüglich und unwiderruflich von seinen Speichermedien löschen.\n\n"
                . "## 5. Dauer der Vereinbarung\n\n"
                . "Die Pflicht zur Geheimhaltung gilt ab Unterzeichnung dieser Vereinbarung und besteht auch nach Beendigung der Zusammenarbeit für einen Zeitraum von 3 Jahren fort.\n\n"
                . "## 6. Schlussbestimmungen\n\n"
                . "Es gilt das Recht der Bundesrepublik Deutschland. Sollten einzelne Bestimmungen dieser Vereinbarung unwirksam sein, bleibt die Wirksamkeit der übrigen Bestimmungen unberührt.\n\n"
                . "## 7. Form und elektronische Unterzeichnung\n\n"
                . "Die Parteien vereinbaren, dass diese Vereinbarung in Textform (§ 126b BGB) geschlossen und elektronisch über das Kundenportal von {{firma}} unterzeichnet werden kann (Eingabe des Namens, gezeichnete Unterschrift, ausdrückliche Zustimmung). Zu jeder Unterzeichnung werden Zeitpunkt, IP-Adresse, eingesetztes Programm und der SHA-256-Hashwert des Dokuments protokolliert; das Signaturprotokoll ist Bestandteil dieser Vereinbarung. Als „schriftliche Zustimmung“ im Sinne von Abschnitt 2 genügt die Textform.\n\n"
                . "Dokument {{dokument_nr}} vom {{datum}}. Die Signaturseite ist Bestandteil dieses Dokuments.\n",
        ],

        // ── Dienstleistungsvertrag (Rahmen) ─────────────────────────
        'service_contract' => [
            'name'         => t('Dienstleistungsvertrag (Rahmen)'),
            'art'          => 'contract',
            'beschreibung' => t('Einfacher Rahmen für laufende Dienstleistungen mit Vergütung, Laufzeit und Haftung.'),
            'optionen'     => [],
            'felder'       => [
                'leistungen'         => t('Beschreibung der Leistungen'),
                'verguetung'         => t('Vergütung (z. B. 95 EUR je Stunde zzgl. USt.)'),
                'zahlungsziel_tage'  => t('Zahlungsziel in Tagen'),
                'vertragsbeginn'     => t('Vertragsbeginn (Datum)'),
                'kuendigungsfrist'   => t('Kündigungsfrist (z. B. drei Monate zum Monatsende)'),
                'gerichtsstand'      => t('Gerichtsstand (Ort)'),
            ],
            'text' => "# Dienstleistungsvertrag\n\n"
                . dok_vorlage_parteien('Auftragnehmer', 'Auftraggeber')
                . "## Vertragsgegenstand\n\n"
                . "1. Der Auftragnehmer erbringt für den Auftraggeber folgende Leistungen: {{leistungen}}\n"
                . "2. Der Auftragnehmer schuldet die sorgfältige Erbringung der Dienste nach dem Stand der Technik, keinen bestimmten Erfolg. Werkleistungen mit Abnahme werden gesondert vereinbart.\n"
                . "3. Einzelaufträge, Angebote und Leistungsbeschreibungen ergänzen diesen Vertrag. Bei Widersprüchen geht der Einzelauftrag vor.\n\n"
                . "## Leistungserbringung\n\n"
                . "1. Der Auftragnehmer bestimmt Ort, Zeit und Art der Leistungserbringung selbst; er unterliegt keinen Weisungen hinsichtlich der Arbeitsgestaltung.\n"
                . "2. Er darf qualifizierte Subunternehmer einsetzen, wenn er sie zur Vertraulichkeit verpflichtet.\n\n"
                . "## Mitwirkung des Auftraggebers\n\n"
                . "Der Auftraggeber stellt rechtzeitig alle für die Leistung erforderlichen Informationen, Zugänge und Inhalte bereit und benennt einen Ansprechpartner. Verzögerungen aufgrund fehlender Mitwirkung gehen nicht zulasten des Auftragnehmers.\n\n"
                . "## Vergütung und Zahlung\n\n"
                . "1. Die Vergütung beträgt: {{verguetung}}\n"
                . "2. Der Auftragnehmer rechnet monatlich ab. Rechnungen sind innerhalb von {{zahlungsziel_tage}} Tagen ohne Abzug zahlbar.\n"
                . "3. Reisekosten und Auslagen werden nur nach vorheriger Abstimmung erstattet.\n\n"
                . "## Nutzungsrechte\n\n"
                . "An den für den Auftraggeber erstellten Arbeitsergebnissen räumt der Auftragnehmer dem Auftraggeber mit vollständiger Zahlung ein einfaches, zeitlich und räumlich unbeschränktes Nutzungsrecht für den vereinbarten Zweck ein. Rechte an vorbestehenden Werkzeugen, Bibliotheken und Know-how des Auftragnehmers bleiben unberührt.\n\n"
                . "## Haftung\n\n"
                . "1. Der Auftragnehmer haftet unbeschränkt bei Vorsatz und grober Fahrlässigkeit, bei Verletzung von Leben, Körper oder Gesundheit sowie nach dem Produkthaftungsgesetz.\n"
                . "2. Bei leicht fahrlässiger Verletzung einer wesentlichen Vertragspflicht ist die Haftung auf den vertragstypischen, vorhersehbaren Schaden begrenzt. Im Übrigen ist die Haftung für leichte Fahrlässigkeit ausgeschlossen.\n\n"
                . "## Vertraulichkeit und Datenschutz\n\n"
                . "1. Beide Parteien behandeln alle ihnen im Rahmen dieses Vertrags bekannt gewordenen vertraulichen Informationen der anderen Partei vertraulich, auch über das Vertragsende hinaus.\n"
                . "2. Soweit der Auftragnehmer personenbezogene Daten im Auftrag verarbeitet, schließen die Parteien eine Vereinbarung nach Art. 28 DSGVO.\n\n"
                . "## Laufzeit und Kündigung\n\n"
                . "1. Der Vertrag beginnt am {{vertragsbeginn}} und läuft auf unbestimmte Zeit.\n"
                . "2. Er kann von jeder Partei mit einer Frist von {{kuendigungsfrist}} in Textform gekündigt werden. Das Recht zur außerordentlichen Kündigung aus wichtigem Grund bleibt unberührt.\n\n"
                . $form . $schluss,
        ],

        // ── AVV-Kurzvorlage ─────────────────────────────────────────
        'avv' => [
            'name'         => t('Auftragsverarbeitung nach Art. 28 DSGVO (AVV, Kurzfassung)'),
            'art'          => 'dpa',
            'beschreibung' => t('Kurze Vereinbarung zur Verarbeitung personenbezogener Daten im Auftrag des Kunden.'),
            'optionen'     => [],
            'felder'       => [
                'leistungen'         => t('Hauptleistung, in deren Rahmen Daten verarbeitet werden'),
                'datenarten'         => t('Arten personenbezogener Daten'),
                'betroffene'         => t('Kategorien betroffener Personen'),
                'toms'               => t('Technische und organisatorische Maßnahmen (Kurzbeschreibung oder Verweis)'),
                'unterauftragnehmer' => t('Unterauftragsverarbeiter (Name, Sitz, Leistung)'),
                'gerichtsstand'      => t('Gerichtsstand (Ort)'),
            ],
            'text' => "# Vereinbarung zur Auftragsverarbeitung\n\n"
                . "gemäß Art. 28 Datenschutz-Grundverordnung (DSGVO)\n\n"
                . dok_vorlage_parteien('Auftragsverarbeiter', 'Verantwortlicher')
                . "## Gegenstand und Dauer\n\n"
                . "1. Der Auftragsverarbeiter verarbeitet personenbezogene Daten im Auftrag des Verantwortlichen im Rahmen folgender Leistung: {{leistungen}}\n"
                . "2. Die Dauer dieser Vereinbarung richtet sich nach der Dauer der Hauptleistung.\n\n"
                . "## Art der Daten und betroffene Personen\n\n"
                . "- Arten personenbezogener Daten: {{datenarten}}\n"
                . "- Kategorien betroffener Personen: {{betroffene}}\n\n"
                . "## Weisungen\n\n"
                . "Der Auftragsverarbeiter verarbeitet die Daten ausschließlich auf dokumentierte Weisung des Verantwortlichen, auch in Bezug auf Übermittlungen in Drittländer, sofern er nicht gesetzlich zur Verarbeitung verpflichtet ist. Er informiert den Verantwortlichen unverzüglich, wenn er der Auffassung ist, dass eine Weisung gegen Datenschutzvorschriften verstößt.\n\n"
                . "## Pflichten des Auftragsverarbeiters\n\n"
                . "1. Er verpflichtet alle zur Verarbeitung befugten Personen zur Vertraulichkeit.\n"
                . "2. Er trifft die nach Art. 32 DSGVO erforderlichen technischen und organisatorischen Maßnahmen: {{toms}}\n"
                . "3. Er unterstützt den Verantwortlichen mit geeigneten Maßnahmen bei der Erfüllung der Rechte betroffener Personen sowie bei den Pflichten aus Art. 32 bis 36 DSGVO.\n"
                . "4. Er meldet dem Verantwortlichen Verletzungen des Schutzes personenbezogener Daten unverzüglich, möglichst innerhalb von 24 Stunden nach Kenntnis.\n"
                . "5. Er stellt dem Verantwortlichen alle erforderlichen Informationen zum Nachweis der Einhaltung dieser Pflichten zur Verfügung und ermöglicht Überprüfungen nach angemessener Vorankündigung.\n\n"
                . "## Unterauftragsverarbeiter\n\n"
                . "Der Verantwortliche genehmigt die folgenden Unterauftragsverarbeiter: {{unterauftragnehmer}}. Über beabsichtigte Änderungen informiert der Auftragsverarbeiter vorab in Textform; der Verantwortliche kann aus wichtigem datenschutzrechtlichem Grund widersprechen. Der Auftragsverarbeiter erlegt Unterauftragsverarbeitern dieselben Pflichten auf.\n\n"
                . "## Löschung und Rückgabe\n\n"
                . "Nach Ende der Leistung löscht der Auftragsverarbeiter alle personenbezogenen Daten oder gibt sie nach Wahl des Verantwortlichen zurück, sofern keine gesetzliche Pflicht zur Speicherung besteht.\n\n"
                . "## Haftung\n\n"
                . "Für die Haftung gilt Art. 82 DSGVO.\n\n"
                . "## Form und elektronische Unterzeichnung\n\n"
                . "1. Diese Vereinbarung wird in einem elektronischen Format im Sinne von Art. 28 Abs. 9 DSGVO geschlossen. Die Parteien vereinbaren die Textform (§ 126b BGB); eine eigenhändige Unterschrift ist nicht erforderlich.\n"
                . "2. Die Unterzeichnung erfolgt elektronisch über das Kundenportal von {{firma}}. Zeitpunkt, IP-Adresse, User-Agent und der SHA-256-Hashwert des Dokuments werden protokolliert; das Signaturprotokoll ist Bestandteil dieser Vereinbarung.\n\n"
                . $schluss,
        ],

        // ── Freitext ────────────────────────────────────────────────
        'blank' => [
            'name'         => t('Leeres Dokument'),
            'art'          => 'other',
            'beschreibung' => t('Eigener Text im Editor, mit Platzhaltern und Signaturseite.'),
            'optionen'     => [],
            'felder'       => [],
            'text'         => "# {{titel}}\n\n" . dok_vorlage_parteien('{{firma}}', 'Vertragspartner') . "\n" . $form,
        ],
    ];
}

/**
 * Die Beschriftungen fuer Platzhalter, die von Hand auszufuellen sind,
 * ueber alle eingebauten Vorlagen. Was hier fehlt, bekommt seinen
 * Namen als Beschriftung.
 *
 * @return array<string, string>
 */
function dok_platzhalter_beschriftungen(): array
{
    $alle = [];
    foreach (dok_vorlagen_eingebaut() as $v) {
        $alle += $v['felder'];
    }
    return $alle;
}
