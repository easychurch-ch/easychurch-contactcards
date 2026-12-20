<?php
declare(strict_types=1);

// Vorschlagstexte für die Willkommensseiten (Ziel der QR-Codes). Je Karte:
//   'ok'    Angaben, die aus den Karten oder von pfimi-sg.ch stammen
//   'draft' erfundene Vorschläge. Sie erscheinen auf der Seite gelb, bis sie in der Verwaltung bearbeitet und freigegeben sind.
// Felder siehe landingFields().

function landingDefaults(): array
{
    return [
        '01' => ['ok' => [
            'eyebrow' => 'Für Familien', 'h1' => 'Eure Kinder sind bei uns willkommen.',
            'lead' => 'Der Sonntagmorgen ist schon voll genug. Darum haben wir den Gottesdienst so gestaltet, dass er für die ganze Familie funktioniert, auch wenn es mal laut wird.',
            'cta1' => 'Den Sonntag mit der Familie erleben', 'cta2' => 'Fragen? Schreibt uns',
            'expect_h' => 'Was euch erwartet',
            'e1t' => 'Kinderbetreuung', 'e2t' => 'Offene Menschen', 'e2x' => 'Wir freuen uns, euch kennenzulernen. Niemand muss etwas können oder wissen.',
            'e3t' => 'Etwas für jedes Alter', 'e3x' => 'Angebote für Kinder, Teenies und Eltern, damit ihr als Familie Anschluss findet.',
            'step_h' => 'So läuft euer erster Besuch',
            'f1q' => 'Was ziehen wir an?', 'f1a' => 'Was euch gefällt. Bei uns sind alle willkommen, wie sie sind.',
        ], 'draft' => [
            'e1x' => 'Für die Kinder gibt es Betreuung in verschiedenen Altersgruppen, von den Kleinsten bis zur Primarschule. So könnt ihr in Ruhe ankommen.',
            's1' => 'Ihr kommt am Sonntag um 9:45 Uhr zur Zürcher Strasse 68b. Parkplätze finden sich in der Nähe.',
            's2' => 'Das Welcome Team zeigt euch, wo die Kinder hinkönnen und wo ihr sitzt. Ihr müsst euch nicht anmelden.',
            's3' => 'Nach dem Gottesdienst trinken wir zusammen Kaffee, die Kinder bekommen etwas zu naschen.',
            'f2q' => 'Müssen meine Kinder allein in eine Gruppe?', 'f2a' => 'Nein. Ihr entscheidet, wann und ob sie mitgehen. Beim ersten Mal dürft ihr gern dabeibleiben.',
            'f3q' => 'Wie laut darf mein Kind sein?', 'f3a' => 'So laut, wie Kinder eben sind. Wir sind auf Familien eingestellt.',
        ]],
        '02' => ['ok' => [
            'eyebrow' => 'Wenn es schwer ist', 'h1' => 'Du musst das nicht allein tragen.',
            'lead' => 'Manchmal ist das Leben schwerer, als man es aushält. Du musst dafür keinen Grund nennen und nichts leisten. Wenn du reden oder jemanden zum Beten brauchst, sind wir da, ohne Druck und ohne Verpflichtung.',
            'cta1' => 'Mit jemandem reden', 'cta2' => 'Am Sonntag vorbeikommen',
            'expect_h' => 'Was du von uns erwarten darfst',
            'e1t' => 'Zuhören', 'e1x' => 'Jemand hört dir zu, ohne Ratschläge, die du nicht wolltest.',
            'e3t' => 'Dein Tempo', 'e3x' => 'Du bestimmst, wann du dich meldest, wie viel du erzählst und ob du überhaupt kommst.',
            'step_h' => 'Dein nächster Schritt, wenn du magst',
            'f1q' => 'Muss ich gläubig sein, um mich zu melden?', 'f1a' => 'Nein. Du bist willkommen, egal was du glaubst.',
            'note_h' => 'Wichtig bei akuter Not',
            'note_x' => 'Die Dargebotene Hand ist rund um die Uhr erreichbar: Telefon 143. Bei Lebensgefahr: 144.',
        ], 'draft' => [
            'e2t' => 'Vertraulich', 'e2x' => 'Was du uns anvertraust, bleibt bei den Menschen, mit denen du sprichst.',
            's1' => 'Schreib uns oder ruf an. Eine Person aus unserem Team meldet sich bei dir, wann es dir passt.',
            's2' => 'Wir treffen uns, wo du dich wohlfühlst: bei einem Kaffee, einem Spaziergang oder bei uns.',
            's3' => 'Du kannst auch einfach am Sonntag um 9:45 Uhr vorbeikommen und hinten sitzen.',
            'f2q' => 'Ersetzt das eine Beratung oder Therapie?', 'f2a' => 'Nein. Wir hören zu und beten mit dir, wenn du möchtest. Wenn du mehr Hilfe brauchst, unterstützen wir dich, sie zu finden.',
        ]],
        '03' => ['ok' => [
            'eyebrow' => 'Für Neugierige und Skeptiker', 'h1' => 'Du darfst alles fragen.',
            'lead' => 'Zweifel und Fragen gehören zum Glauben dazu. Bei uns musst du nichts glauben, bevor du kommst. Schau einfach, wie wir Gottesdienst feiern, und entscheide selbst, wie nah du dabei sein willst.',
            'cta1' => 'Sonntag unverbindlich ansehen', 'cta2' => 'Meine Frage stellen',
            'expect_h' => 'Was dich erwartet',
            'e1t' => 'Zeitgemässe Musik', 'e1x' => 'Wir feiern Jesus mit moderner Musik, ohne verstaubte Liturgie.',
            'e2t' => 'Aktuelle Themen', 'e2x' => 'Predigten über Fragen, die uns im Alltag bewegen.',
            'e3t' => 'Keine Verpflichtung', 'e3x' => 'Du wirst nicht auf die Bühne geholt, nicht angesprochen und nicht gedrängt.',
            'step_h' => 'So kannst du es ausprobieren',
            's1' => 'Komm am Sonntag um 9:45 Uhr. Du kannst gern hinten sitzen.',
            's2' => 'Oder schau zuerst von zu Hause im Livestream zu.',
            'f1q' => 'Was, wenn ich gar nicht an Gott glaube?', 'f1a' => 'Dann bist du trotzdem willkommen. Ehrliche Fragen sind uns lieber als schnelle Antworten.',
        ], 'draft' => [
            's3' => 'Danach gibt es Kaffee, und wenn du magst, ein Gespräch. Dein Gutschein gilt für Kaffee und Gebäck.',
            'f2q' => 'Gibt es einen Ort, um in Ruhe zu fragen?', 'f2a' => 'Ja: einmal im Monat einen Fragen-Abend bei Kaffee und Kuchen, und in den Kleingruppen. Ohne Vorwissen.',
            'f3q' => 'Muss ich etwas mitsingen oder mitbeten?', 'f3a' => 'Nein. Du kannst einfach zuhören und beobachten.',
        ]],
        '04' => ['ok' => [
            'eyebrow' => 'You are welcome', 'h1' => 'New in St.Gallen? You belong here.',
            'lead' => 'Moving to a new city is hard. We are a church with people from many countries, and we would love to meet you. On Sundays we can translate our service into English on your phone.',
            'cta1' => 'Join us this Sunday', 'cta2' => 'Ask us anything',
            'expect_h' => 'What to expect',
            'e1t' => 'Your language', 'e1x' => 'Tell our welcome team that you speak English, and we will help you follow the service on your phone.',
            'e3t' => 'Coffee afterwards', 'e3x' => 'Stay for coffee and a chat. Your voucher covers coffee and a pastry.',
            'step_h' => 'Your first Sunday',
            's1' => 'Come to Zürcher Strasse 68b on Sunday at 9:45 am.', 's2' => 'Say hello to the welcome team at the entrance.', 's3' => 'Afterwards we have coffee together.',
            'f1q' => 'Do I need to speak German?', 'f1a' => 'No. We translate the service on request, and many people here speak English.',
            'f3q' => 'What do I wear?', 'f3a' => 'Whatever you like. Come as you are.',
        ], 'draft' => [
            'e2t' => 'People like you', 'e2x' => 'Many of us have arrived somewhere new before. There is a small international circle that meets for lunch once a month.',
            'f2q' => 'Is there something for my kids?', 'f2a' => 'Yes, there is childcare for different age groups during the service.',
        ]],
        '05' => ['ok' => [
            'eyebrow' => 'Für Teenies und Jugendliche', 'h1' => 'Bring deine Freunde mit.',
            'lead' => 'Du musst hier nichts darstellen. Bei uns triffst du Leute in deinem Alter, die ehrlich sind, Spass haben und auch mal Fragen stellen. Komm allein oder zu zweit.',
            'cta1' => 'Nächstes Treffen ansehen', 'cta2' => 'Schreib uns',
            'expect_h' => 'Wo du dabei sein kannst',
            'e1t' => 'Teenie Treff', 'e2t' => 'Royal Rangers', 'e3t' => 'Underground Church',
            'step_h' => 'Dein erster Besuch',
            'f1q' => 'Muss ich was mitbringen?', 'f1a' => 'Nur dich. Und gern einen Freund oder eine Freundin.',
        ], 'draft' => [
            'e1x' => 'Abhängen, Spiele, reden. Freitag, 19:00 bis 21:30 Uhr, für Teenies ab 13 Jahren.',
            'e2x' => 'Abenteuer, Lager, Pfadi-Feeling: draussen mit Freunden. Samstag, 14:00 bis 17:00 Uhr.',
            'e3x' => 'Gottesdienst in deinem Stil, mit Livemusik und Raum für Fragen. Jeden ersten Sonntag im Monat, 19:00 Uhr.',
            's1' => 'Such dir ein Treffen aus. Alle sind offen für Neue.', 's2' => 'Bring jemanden mit, oder wir stellen dich vor.',
            's3' => 'Dein Gutschein gilt für Kaffee und Gebäck. Gönn dir was.',
            'f2q' => 'Wissen meine Eltern, was ich da mache?', 'f2a' => 'Du kannst ihnen diese Seite zeigen. Bei uns ist alles offen, und unsere Leiter sind gern bereit, mit deinen Eltern zu reden.',
            'f3q' => 'Wer ist bei den Treffen dabei?', 'f3a' => 'Erfahrene Leiterinnen und Leiter und viele Jugendliche in deinem Alter.',
        ]],
        '06' => ['ok' => [
            'eyebrow' => 'Für Seniorinnen und Senioren', 'h1' => 'Bei uns ist ein Platz für dich am Tisch.',
            'lead' => 'Sie sind herzlich eingeladen. Bei uns finden Sie Gesellschaft, gute Gespräche und Menschen, die sich Zeit nehmen. Wenn der Weg zu uns beschwerlich ist, helfen wir Ihnen gern.',
            'cta1' => 'Sonntag besuchen', 'cta2' => 'Hilfe beim Hinkommen anfragen',
            'expect_h' => 'Was Sie erwartet',
            'e1t' => 'Gottesdienst', 'e1x' => 'Jeden Sonntag um 9:45 Uhr, mit Musik und einer verständlichen Predigt.',
            'e2t' => 'Nachmittage', 'e3t' => 'Hilfe beim Hinkommen',
            'step_h' => 'So kommen Sie zu uns',
            'f2q' => 'Muss ich mich anmelden?', 'f2a' => 'Nein. Kommen Sie einfach vorbei.',
        ], 'draft' => [
            'e2x' => 'Gesellschafts- und Filmnachmittage bei Kaffee und Kuchen, jeden ersten Donnerstag im Monat um 14:30 Uhr.',
            'e3x' => 'Sagen Sie uns, was Sie brauchen. Auf Wunsch holen wir Sie zu Hause ab und bringen Sie wieder heim.',
            's1' => 'Rufen Sie uns bis Samstagmittag an oder schreiben Sie uns.', 's2' => 'Wir erwarten Sie am Eingang an der Zürcher Strasse 68b und begleiten Sie zu Ihrem Platz.',
            's3' => 'Nach dem Gottesdienst trinken wir Kaffee. Ihr Gutschein gilt für Kaffee und Gebäck.',
            'f1q' => 'Gibt es Treppen und Sitzplätze?', 'f1a' => 'Der Zugang ist stufenlos, und es gibt Plätze nach Wunsch. Eine Höranlage ist vorhanden.',
            'f3q' => 'Kann ich jemanden mitbringen?', 'f3a' => 'Gern. Bringen Sie Ihre Freundin, Ihren Nachbarn oder die Familie mit.',
        ]],
        '07' => ['ok' => [
            'eyebrow' => 'Herzlich willkommen', 'h1' => 'Schön, dass du da bist!',
            'lead' => 'Du hast zu uns gefunden, das freut uns. Fühl dich wie zu Hause. Hier erfährst du, was als Nächstes möglich ist und wie du Menschen kennenlernen kannst.',
            'cta1' => 'Wie geht es weiter?', 'cta2' => 'Fragen stellen',
            'expect_h' => 'Wie es weitergehen kann',
            'e1t' => 'Kaffee nach dem Gottesdienst', 'e1x' => 'Der einfachste Weg, Menschen kennenzulernen. Dein Gutschein gilt für Kaffee und Gebäck.',
            'e2t' => 'Kleingruppen', 'e2x' => 'Kleine Gruppen, in denen man sich kennt, betet und gemeinsam wächst.',
            'e3t' => 'Livestream', 'e3x' => 'Wenn du einmal nicht kommen kannst, feierst du von zu Hause mit.',
            'step_h' => 'Deine nächsten Schritte',
            's1' => 'Sprich unser Welcome Team an, wenn du Fragen hast.', 's2' => 'Schau dir die Kleingruppen an und melde dich bei einer, die zu dir passt.',
            'f1q' => 'Kann ich mich einbringen?', 'f1a' => 'Ja. Sag uns einfach, wo du Lust hast mitzumachen.',
        ], 'draft' => [
            's3' => 'Lass uns deine Kontaktdaten da, wenn du Neuigkeiten möchtest. Wir melden uns nur, wenn du das willst.',
            'f2q' => 'Wo erfahre ich, was ansteht?', 'f2a' => 'Im Gottesdienst, auf unserer Website unter «Agenda» und bei unserem Welcome Team.',
        ]],
        '09' => ['ok' => [
            'eyebrow' => 'Für Kinder und ihre Eltern', 'h1' => 'Komm und erlebe Abenteuer!',
            'lead' => 'Spiele, Geschichten und neue Freunde. Bei den Royal Rangers erlebst du draussen Abenteuer, und an den Kindernachmittagen gibt es immer etwas zu entdecken. Zeig diese Seite deinen Eltern und kommt zusammen vorbei.',
            'cta1' => 'Nächster Termin', 'cta2' => 'Für Eltern: Fragen',
            'expect_h' => 'Das erlebst du',
            'e1t' => 'Royal Rangers', 'e2t' => 'Kindernachmittage', 'e3t' => 'Neue Freunde', 'e3x' => 'Hier findest du Kinder, die auch gerne draussen sind und Neues ausprobieren.',
            'step_h' => 'So kommt ihr zum ersten Mal',
            'note_h' => 'Für Eltern',
        ], 'draft' => [
            'e1x' => 'Wie Pfadi mit Lagerfeuer, Rätseln und Abenteuern, für Kinder ab 6 Jahren. Samstag, 14:00 bis 17:00 Uhr.',
            'e2x' => 'Spiele, Basteln und spannende Geschichten, einmal im Monat am Mittwochnachmittag, 14:00 bis 16:30 Uhr.',
            'note_x' => 'Beim ersten Mal dürfen Sie gern dabeibleiben. Die Treffen sind kostenlos, nur für Lager erheben wir einen Unkostenbeitrag. Unsere Leitenden arbeiten nach einem Kinderschutzkonzept.',
            's1' => 'Schaut euch gemeinsam den nächsten Termin an.', 's2' => 'Kommt vorbei, ein Elternteil darf dabeibleiben.',
            's3' => 'Euer Gutschein gilt für Kaffee und Gebäck, für die Eltern nach dem Gottesdienst.',
            'f1q' => 'Was kostet das?', 'f1a' => 'Die Treffen kosten nichts. Für Lager gibt es einen Unkostenbeitrag.',
            'f2q' => 'Ab welchem Alter?', 'f2a' => 'Die Royal Rangers sind ab 6 Jahren, die Kindernachmittage für alle Primarschulkinder.',
        ]],
        '10' => ['ok' => [
            'eyebrow' => 'Neu in der Schweiz', 'h1' => 'Willkommen! Du bist nicht allein.',
            'lead' => 'Alles ist neu: die Sprache, die Menschen, der Alltag. Wir verstehen das. Bei uns findest du Menschen, die dir helfen und mit dir Kaffee trinken.',
            'cta1' => 'Am Sonntag kommen', 'cta2' => 'Schreib uns',
            'expect_h' => 'Was wir für dich tun',
            'e1t' => 'Übersetzung', 'e1x' => 'Sag uns am Eingang deine Sprache. Oft können wir auf deinem Handy übersetzen.',
            'e2t' => 'Kaffee und Gespräch', 'e2x' => 'Nach dem Gottesdienst trinken wir zusammen Kaffee. Das ist ein guter Ort zum Ankommen.',
            'e3t' => 'Hilfe im Alltag',
            'step_h' => 'So kommst du zu uns',
            's1' => 'Sonntag, 9:45 Uhr, Zürcher Strasse 68b.', 's2' => 'Sag dem Welcome Team deine Sprache.', 's3' => 'Nachher: Kaffee und Gebäck. Dein Gutschein gilt dafür.',
            'f2q' => 'Kostet das etwas?', 'f2a' => 'Nein. Du bist eingeladen.',
        ], 'draft' => [
            'e3x' => 'Wir kennen Fragen zu Wohnung, Schule und Ämtern und zeigen dir, wohin du dich wenden kannst.',
            'f1q' => 'Muss ich Deutsch sprechen?', 'f1a' => 'Nein. Wir helfen dir mit Übersetzung, auf Wunsch auf Französisch oder Englisch, und oft auch in weiteren Sprachen.',
            'f3q' => 'Gibt es etwas für meine Kinder?', 'f3a' => 'Ja. Während des Gottesdienstes gibt es Betreuung für Kinder in verschiedenen Altersstufen.',
        ]],
        '11' => ['ok' => [
            'eyebrow' => 'Menschen aus vielen Ländern', 'h1' => 'Wir sprechen deine Sprache.',
            'lead' => 'Bei uns treffen sich Menschen aus vielen Ländern. Sag uns am Eingang deine Sprache: Oft können wir den Gottesdienst auf deinem Handy übersetzen.',
            'cta1' => 'Am Sonntag kommen', 'cta2' => 'Schreib uns',
            'expect_h' => 'Was dich erwartet',
            'e1t' => 'Übersetzung aufs Handy', 'e2t' => 'Menschen wie du', 'e2x' => 'Menschen aus vielen Ländern feiern hier zusammen.',
            'e3t' => 'Kaffee danach', 'e3x' => 'Zeit zum Kennenlernen. Dein Gutschein gilt für Kaffee und Gebäck.',
            'step_h' => 'So kommst du zu uns',
            's1' => 'Sonntag, 9:45 Uhr, Zürcher Strasse 68b.', 's2' => 'Sag am Eingang deine Sprache.', 's3' => 'Bleib nachher zum Kaffee.',
            'langs_h' => 'In deiner Sprache',
        ], 'draft' => [
            'e1x' => 'Auf Wunsch in Französisch oder Englisch, und oft auch in Arabisch, Türkisch, Amharisch oder Tamilisch.',
            'l1' => 'نحن نتكلم لغتك', 'l2' => 'Senin dilini konuşuyoruz', 'l3' => 'ቋንቋዎን እንናገራለን', 'l4' => 'நாங்கள் உங்கள் மொழியைப் பேசுகிறோம்',
            'f1q' => 'Welche Sprachen gibt es?', 'f1a' => 'Welche Sprachen wir übersetzen, hängt von den Menschen ab, die gerade da sind. Sag uns einfach, was du sprichst.',
            'f2q' => 'Muss ich Deutsch können?', 'f2a' => 'Nein. Wir finden gemeinsam einen Weg.',
        ]],
    ];
}

// Angaben der Gemeinde, die auf allen Seiten vorkommen (je Sprache)
function siteDefaults(): array
{
    $contact = ['person' => 'Anna Muster, Welcome Team', 'phone' => '071 123 45 67', 'email' => 'welcome@pfimi-sg.ch'];
    return [
        'de' => ['ok' => [
            'time' => 'Sonntag, 9:45 Uhr', 'address' => 'Pfimi – Kirche Waldau, Zürcher Strasse 68b, 9000 St.Gallen',
            'gift' => 'Beim ersten Besuch erhältst du ein Geschenk von uns. Dein Gutschein von der Karte gilt für Kaffee und Gebäck.',
            'live' => 'Zu Hause? Du kannst den Gottesdienst im Livestream mitfeiern.',
            'contact_url' => 'https://www.pfimi-sg.ch/kontakt/',
        ], 'draft' => $contact],
        'en' => ['ok' => [
            'time' => 'Sunday, 9:45 am', 'address' => 'Pfimi – Kirche Waldau, Zürcher Strasse 68b, 9000 St.Gallen',
            'gift' => 'First-time visitors receive a small gift from us. Your voucher from the card covers coffee and a pastry.',
            'live' => 'At home? You can join the service via livestream.',
            'contact_url' => 'https://www.pfimi-sg.ch/kontakt/',
        ], 'draft' => $contact],
    ];
}
