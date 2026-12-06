# Backup and isolated recovery
Back up PostgreSQL, the deployed revision and environment secrets separately. Store the database backup encrypted outside the VPS. From the Compose project directory, with the correct environment loaded, use:
```sh
docker compose exec -T db pg_dump -U observatory -Fc observatory > observatory.dump
pg_restore --list observatory.dump
```
Restore into an isolated project with a new database volume and external notifications disabled. Before importing, verify the target database is empty. From that isolated project run:
```sh
docker compose exec -T db pg_restore --exit-on-error --no-owner -U observatory -d observatory < observatory.dump
docker compose run --rm app php artisan migrate:status
docker compose exec -T db psql -U observatory -c 'select source, count(*) from quotes group by source'
```
Compare wallet balances, trade counts, signal counts and the last exchange cursor against the backup source. Test owner login and queue actions on the isolated copy. Redis contains cooldowns and pending jobs. Keep notifications disabled after cache loss until the delivery cooldown has elapsed. The production database restore drill below covers database recovery. Off-host backup retention remains outstanding.

In the Cloud verification environment, a private PostgreSQL Compose instance was dumped, restored into an empty restore_check database and verified to contain all 772 seeded market quotes. No personal data or production database was used.

For the PoE Intelligence deployment, scope the dump to its production db service. Capture the deployed Git SHA, migration status, quote counts grouped by source and league, latest observed time, review/trade counts and exchange cursors alongside the dump. Restore with the same application revision into a fresh volume in a separate project. Start only the restore database until outbound collection and notification credentials have been removed from the isolated runtime. Compare those inventory values before starting the restored web service. A web-only restart on production exercises volume persistence separately from the restore drill.

On 6 December 2026 (Brisbane), a custom-format dump from the PoE production db was restored into an empty PostgreSQL container running the same image with networking disabled and temporary storage. The restored inventory matched production for 27 migrations, 499 GGG quotes, their latest observation, the exchange cursor, wallet balances and counts of signals, trades and reviews. No application, worker or notifications ran against the restored database. The same inventory survived a separate web-only restart. The streamed drill did not create an off-host backup.
