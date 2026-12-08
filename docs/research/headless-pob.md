# Headless Path of Building proof of concept

Executed 8 December 2026 in a cloud Linux workspace, with no user inventory, account, Coolify or Telegram connection. Both community engines ran the same synthetic one-slot equipment swap. This is a feasibility check only; it does not establish desktop parity, real item import, game 1.0 support or production isolation.

| Engine source | Passive tree loaded | Fireball total DPS | Life |
| --- | --- | --- | --- |
| [PoE 1 dev at 55021d3](https://github.com/PathOfBuildingCommunity/PathOfBuilding/tree/55021d35f0c4c60a34a5abc3408966fe219a4174) | 3.30 | 1608.566667 → 1930.416667 (+20.0085%) | 110 → 60 |
| [PoE 2 dev at 85a2b8d](https://github.com/PathOfBuildingCommunity/PathOfBuilding-PoE2/tree/85a2b8dbe5b4cfe7b9cd13f5b0e7bf61b64f3326) | 0_5 | 124.833333 → 149.800000 (+20.0000%) | 118 → 65 |

The [fixture](../../tests/fixtures/pob/fireball-ring.lua) loads a level-20 Fireball gem and replaces a synthetic +50 life Iron Ring with a synthetic 20% increased spell damage Iron Ring. It checks that Ring 2 stayed empty and reads both stats from PoB. Absolute numbers describe only this toy setup. The PoE 2 pin printed missing passive-node warnings on startup and still completed the fixture. Investigate those warnings before using that pin for a real imported tree.

Used LuaJIT [2460b3f](https://github.com/LuaJIT/LuaJIT/tree/2460b3ff93a1c955de3d62cfc825de7d68dc272e), the revision named by the upstream Dockerfiles, and compiled the lua-utf8 module from [a845c5b](https://github.com/starwing/luautf8/tree/a845c5b7f89995b7e1f10e34608fd2fa37ea9d87). With those available, run from the pinned engine checkout’s `src` directory, using an absolute fixture path:

```sh
HOME="$(mktemp -d)" CI=true \
LUA_PATH='../runtime/lua/?.lua;../runtime/lua/?/init.lua;;' \
LUA_CPATH='/path/to/compiled/modules/?.so;;' \
timeout 20 /path/to/luajit /absolute/path/to/tests/fixtures/pob/fireball-ring.lua </dev/null
```

Next: compare one actual build and exact item with the matching desktop application, then verify rejection of unsupported inputs and isolate an optional read-only calculation runner from the Laravel web and Telegram services. Pin both engine and data versions; treat unexpected tree or import warnings as an incomplete result. No integration command or endpoint is enabled.
