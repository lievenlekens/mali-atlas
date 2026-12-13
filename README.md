# Mali Atlas

Klantplatform van Mali Media Group op atlas.malimedia.be: per klant één dossier met marketingplannen, budget per markt, kanaal en maand, beslissingen en taken. Klanten en partners krijgen een eigen login en zien alleen wat Mali Media deelt.

## Rollen

| Rol | Ziet | Kan |
| --- | --- | --- |
| Beheerder | Alles, ook interne financiën | Gebruikers en toegang beheren, plannen maken en delen |
| Accountmanager | Klanten waar hij of zij in het team zit, ook interne financiën | Plannen maken, wijzigen en delen |
| Uitvoerder | Plannen van zijn of haar klanten, zonder interne financiën | Beslissingen en taken noteren |
| Klant: beslisser | Gedeelde plannen met bedragen (als dat aan staat), gedeelde beslissingen, taken | Bekijken en afdrukken |
| Klant: medewerker | Gedeelde plannen zonder bedragen, taken | Bekijken |
| Partner of agency | Alleen kanalen die op "zichtbaar" staan, zonder bedragen, en partnertaken | Bekijken |

## Eerste installatie op Plesk

1. Plesk > atlas.malimedia.be > Git: koppel `lievenlekens/mali-atlas`, branch `productie`, en deploy naar de map `atlas.malimedia.be`. De documentmap is `atlas.malimedia.be/public`.
2. Maak in de map `atlas.malimedia.be` het bestand `.env` aan, op basis van `.env.example`. Vul `DB_DATABASE`, `DB_USERNAME` en `DB_PASSWORD` in met de gegevens van de database in Plesk.
3. Draai via Plesk > Geplande taken > "Run a PHP script" (PHP 8.3), telkens met "Run Now":
   - `atlas.malimedia.be/artisan` met argumenten `key:generate --force`
   - `atlas.malimedia.be/artisan` met argumenten `migrate --force`
   - `atlas.malimedia.be/artisan` met argumenten `atlas:selftest`
4. Surf naar https://atlas.malimedia.be/setup en maak de eerste beheerder aan.

## Bij elke nieuwe versie

1. Plesk Git: "Pull now" en daarna "Deploy now".
2. `artisan migrate --force` en daarna `artisan atlas:selftest`.
