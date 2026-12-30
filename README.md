# Odelsarv for WordPress

Utvidelsen viser varene fra gårdens utsalg i Odelsarv på gårdens egen WordPress-side, med blokken «Odelsarv varer» eller kortkoden `[odelsarv]`. Kjøpet skjer i Odelsarv.

| Mappe | Innhold |
| --- | --- |
| `odelsarv/` | Utvidelsen, slik den ligger i zip-filen. Ren PHP, JS og CSS uten byggesteg |
| `tests/` | Tester uten WordPress og uten nett, med eksempeldata i `tests/fixtures/` |
| `bin/` | Versjonssjekk og bygging av zip-filen |

## Utvikling

Krever PHP med `curl`, og `zip`.

```sh
php tests/run.php          # tester mot eksempeldataene
php tests/run.php out/     # skriver også HTML-en for hvert tilfelle
php tests/run.php --live   # samme tester mot Odelsarv sin testserver
bin/build.sh               # lager dist/odelsarv-wordpress.zip
```

Kjør `--live` før en utgivelse. Da ser du om serveren fortsatt svarer slik eksempeldataene sier.

## Ny versjon

1. Endre versjonen tre steder: `Version` og `ODELSARV_VERSION` i `odelsarv/odelsarv.php`, og `Stable tag` i `odelsarv/readme.txt`.
2. Slå sammen til `main`, og push taggen: `git tag v0.1.3 && git push origin v0.1.3`. Da lages en utgivelse på GitHub med zip-filen.
3. Legg zip-filen inn som `public/odelsarv-wordpress.zip` i `odelsarv-app` med en PR. Bonden laster den ned fra `https://odelsarv.app/odelsarv-wordpress.zip`, og appen lenker dit. Adressen må derfor ikke endres.

Utvidelsen oppdaterer seg ikke selv. Bonden må installere den nye zip-filen for hånd.

## Avtalen med odelsarv-app

Disse tingene ligger i `odelsarv-app`, og utvidelsen er avhengig av dem. Gamle versjoner blir stående hos bøndene, så endringer der må også virke med dem.

| Hva | Hvor i `odelsarv-app` |
| --- | --- |
| Varelisten: adressen og feltene utvidelsen leser | `supabase/functions/public-catalog/` og `supabase/functions/_shared/public-catalog.ts` |
| Kortkoden bonden kopierer, `[odelsarv utsalg="…"]` | `lib/websiteEmbed.ts` |
| Lenkene id-en leses fra: `/outlet/<id>`, `productId=` og `produkt=` | Appens adresser |

Eksempeldataene i `tests/fixtures/outlet.json` er oppdiktede varer, satt i form av `publicProduct` i `odelsarv-app`. Endres feltene der, må filen oppdateres her.
