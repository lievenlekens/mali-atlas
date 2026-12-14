# Mali Atlas

Laravel 13 / PHP 8.3 klantplatform van Mali Media Group: marketingplannen, budgetverdeling, beslissingen en taken per klant, met een omgeving voor klanten en partners. Draait op Plesk (Cloud86) naast nieuwsbrieven.malimedia.be, zonder SSH en zonder Composer op de server.

- Rechten: alles loopt via `app/Support/Access.php`. Standaard dicht: een externe ziet een plan pas als het gedeeld is, en alleen wat zijn rol toelaat. Interne velden (commissie tenzij gedeeld, facturatie, geboekt/gefactureerd, interne notities) komen nooit in `resources/views/portal/*` of in de klantafdruk. Sinds 14-12-2026 (beslissing Lieven) zien klanten die bedragen mogen zien wel de opdeling mediakost en management fee; partners en medewerkers zonder bedragen nooit.
- Budget: `app/Services/BudgetCalculator.php` (totaal → markt % → kanaal % → maand via seizoensverdeling; vergoeding eraf = mediakost; CPM/CPC → views/kliks).
- Testen: `php artisan atlas:selftest` (draait in een transactie die altijd teruggedraaid wordt). Moet altijd slagen voor een deploy.
- Interface en teksten in het Nederlands. Huisstijl Mali Media Group (`public/css/app.css`, geen build-stap): navy #013047, goud #DBBF79, Poppins.
- Deploy: branch `productie` = main + `vendor/`. Plesk Git: "Pull now" en "Deploy now"; artisan via Plesk > Geplande taken > "Run a PHP script" met PHP 8.3.
