# KISS Miete

Ein kleines WordPress-Plugin, mit dem du tageweise vermietest, was du willst: einen Festraum, ein Ferienhaus, einen Anhänger oder den Rasenmäher. Ohne Shop, ohne Pro-Version, ohne Werbung.

## Installation

1. [kiss-miete.zip herunterladen](https://github.com/sybnex/wordpress-renting-plugin/releases/latest/download/kiss-miete.zip)
2. In WordPress: *Plugins → Installieren → Plugin hochladen*, Datei wählen, aktivieren.
3. *Vermietung → Einstellungen*: Vermieter, Mailadresse und Feiertage eintragen.
4. *Vermietung → Übergabeplan*: Personen erfassen und den Wochen zuteilen (nur wenn nötig).
5. *Vermietung → Neues Objekt*: Preise, Regeln, Vertrag, Bilder und Beschreibung.

Neue Versionen erscheinen danach wie bei jedem anderen Plugin unter *Dashboard → Aktualisierungen*. Wer automatische Updates will, schaltet sie in der Pluginliste ein.

## So läuft eine Miete ab

1. Der Mieter wählt im Kalender einen freien Tag, sieht den Preis, füllt das Formular aus und akzeptiert den Vertrag.
2. Er erhält eine Mail mit einem Link und bestätigt dort seine Anfrage. Das Datum ist eine Stunde lang vorgemerkt, danach wird es ohne Bestätigung wieder frei. Erst nach der Bestätigung erfahren Büro und die zuständige Person im Übergabeplan davon.
3. Du bestätigst oder lehnst ab, mit einem Klick in der Liste *Buchungen*. Der Mieter wird informiert und bekommt mit der Bestätigung den Kontakt für die Übergabe.
4. Ist das Geld da, markierst du die Buchung als bezahlt. *Abrechnung* zeigt pro Jahr Total, bezahlt und offen, mit Export für Excel.

Das Plugin wickelt keine Zahlungen ab.

## Anzeigen

Jedes Objekt hat eine eigene Seite unter `/miete/…`. Anderswo hilft der Block **Vermietung** oder ein Shortcode:

| Shortcode | zeigt |
| --- | --- |
| `[miete]` | Übersicht aller Objekte |
| `[miete objekt="ofenhaus"]` | Preise, Kalender und Formular eines Objekts (dessen Titelform) |

## Gut zu wissen

- **Preise:** Ein leerer Wochentag ist nicht mietbar. Feiertage werden berechnet, welche gelten, wählst du in den Einstellungen.
- **Vorlaufzeit:** Pro Objekt legst du fest, wie viele Tage im Voraus man mindestens bucht (Vorgabe: 2) und wie viele Monate höchstens.
- **Rabatt:** Der Mieter hakt ihn an, du prüfst ihn vor dem Bestätigen.
- **Anfragen per Mail oder Telefon:** *Vermietung → Neue Buchung* erfassen. Der Tag ist sofort belegt, der Preis wird berechnet, und die Bestätigung geht per Mail an Mieter und Übergabe. Mindestfrist und Mietdauer gelten hier nicht.
- **Tage sperren:** Neue Buchung mit dem Status «Gesperrt (Eigenbedarf)».
- **Vertrag:** Er ist freiwillig. Ohne Text gilt die bestätigte Buchung. Der mitgelieferte Text ist nur ein Beispiel. Bitte vor dem Einsatz anpassen und prüfen. Jede Buchung behält den Text, den der Mieter akzeptiert hat.
- **Stornieren:** Der Mieter kann es über den Link in seiner Mail selbst, bis zur Frist, die du pro Objekt einstellst (Vorgabe: 14 Tage vorher). Alle Beteiligten werden informiert.
- **Schutz vor Missbrauch:** Pro Stunde höchstens 5 Anfragen pro Internetanschluss und 20 insgesamt. Anfragen mit falscher Mailadresse kommen nie bei dir an.
- **Hinweise mit der Bestätigung:** Text pro Objekt, den nur bestätigte Mieter erhalten, z. B. wohin der Schlüssel bei der Rückgabe kommt.
- **Rolle:** Wer nur die Vermietung betreut, bekommt die Rolle «Vermietung verwalten» und sieht sonst nichts von WordPress ausser Mediathek und eigenem Profil.
- **Mails:** Das Plugin verschickt sie über WordPress. Kommen sie nicht an, hilft ein SMTP-Plugin.
- **Datenschutz:** Mieterdaten bleiben in deinem WordPress und werden nach der eingestellten Frist gelöscht (Standard: 24 Monate nach der Miete). Objekt, Datum und Betrag bleiben für die Abrechnung.

## Technik

PHP ab 7.4, WordPress ab 6.5. Keine Bibliotheken, kein Build-Schritt. Tests:

```bash
php tests/miete.php && php tests/texte.php
```

Eine neue Version: Nummer in `kiss-miete.php` (zweimal) erhöhen, Eintrag in `CHANGELOG.md`, auf `main` pushen. Den Rest macht GitHub.

Lizenz: GPL-2.0-or-later
