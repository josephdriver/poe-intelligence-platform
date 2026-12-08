# PoE 2 inventory and personal stash access
Checked 8 December 2026. This is a source review, not a signed-in integration test.

| Surface | What the evidence supports | Decision |
| --- | --- | --- |
| Character snapshots | GGG documents the PoE 2 realm on Get Character with the account:characters scope, whose generic summary mentions inventory. The detailed Character type marks inventory and rucksack as PoE 1 only. Hideout Butler reports PoE 2 equipped gear working with official OAuth. | Verify an authorised PoE 2 equipped-gear read separately. Use PoE 1 for the backpack timing test; treat the PoE 2 bag as unexposed, not empty. |
| Personal private stash tabs | GGG labels account, guild and public stash endpoints PoE 1 only. Hideout Butler reports no live PoE 2 private stash API. No independently verified supported multi-tab private sync surfaced in the projects reviewed. | Do not model a private stash as complete or tell the user we can sync all tabs. |
| Public listing mirrors | PoeStash Sync documents reading non-empty public PoE 2 tabs via the official trade website, with a delay. POE2Stash obtains items from the trade website, and poe2way describes public tabs only. This is not the documented public stash API. | Treat as evidence of limited visibility, not an approved private sync route. Do not publish private loot or list items just to capture them. |
| Unofficial tools | One project advertises stash access but requires a browser session credential. A separate class of tools reads game state locally or depends on screen/clipboard input. | Do not collect session cookies, read game memory, or automate game inputs. Do not rely on claims as proof of current private API access. |
| Private capture fallback | GGG permits independent tools to read screen or clipboard once per manual key press when the player knows how data is used. | Start with intentional item text paste and an opt-in screenshot of an open tab. Treat that image as triage, not exact mods or a whole-stash inventory. Confirm exact rolls from item text. No screenshots are implemented in the current prototype. |

GGG’s developer page says new OAuth app registrations cannot currently be processed. Character access for an already-approved integration is not proof this project has that scope. Check actual authorised access before committing to automatic sync. Creating a character alone does not grant API access.

For tonight, keep the working paste-only pre-vendor test independent of account access. If authorised character access already exists, test equipped gear in PoE 2 and backpack freshness in PoE 1; otherwise record the block. For multi-tab sessions, the next experiment is deliberately captured private review snapshots, not an assumption that one backpack covers the session. Track coverage and capture time per tab; never mark uncaptured items as disposable.

For later league play, add optional currency spreads and repeatable volume opportunities only once data and liquidity support them. Rank by observed wallet, available size, fees/gold, estimated net per cycle and realistic repeatability. The two-to-four-week timing is an expectation, not a hard gate. Keep execution manual and suppress suggestions that require currency the player does not have.

Sources: [GGG API reference](https://www.pathofexile.com/developer/docs/reference#characters), [GGG access and tool rules](https://www.pathofexile.com/developer/docs), [Hideout Butler](https://hideoutbutler.com/), [PoeStash changelog](https://www.poestash.com/changelog), [POE2Stash](https://github.com/micahriggan/poe2stash), [poe2way](https://www.poe2way.com/overlay).

## Owner-side probe

Run only with an approved account:characters token in a trusted interactive terminal. The probe prompts for the token without echo; do not put it in chat, shell arguments, project files or logs. It makes one GET and prints coverage, equipment/skill/bag counts and retrieval time only. It does not print the token or raw gear. It does not persist a snapshot or schedule refreshes.

```sh
php artisan companion:character-probe poe2 "EXACT LEAGUE" "EXACT CHARACTER" --user-agent="REGISTERED OAUTH USER AGENT"
```

For PoE 1, use `poe1` and an approved PoE 1 character. To measure availability lag, first record a baseline and then move one distinct non-stackable item from stash into the bag without changing anything else. Note the time and retry manually within the provider’s rate limits. The first increased entry count gives an observation bound, not a provider timestamp. PoE 2 must report `not_exposed` for the bag; a gear snapshot can still support a future Path of Building import. Neither game’s live OAuth grant has been tested here.
