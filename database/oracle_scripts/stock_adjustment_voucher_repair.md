# Stock Adjustment vouchers: deployment and explicit repair

The configuration owner is `BUSINESS_ID + COMPANY_ID + BRANCH_ID`.
For SA, select the owner's row with `BRANCH_ID = stock.branch_id` and
`ACC_BRANCH_ID = stock.branch_id`. The 18 target rows per owner are valid;
they are not duplicates. SA no longer borrows another owner's settings.
Transfer/receiving configuration selection is unchanged.

Confirmed from supplied findings: owner/target 19/19 uses the same debit and
credit account; owner/target 19/20 also has an identical pair; branch 5 has
no adjustment pair. The previous configuration form accepted identical pairs
while the voucher service rejected them. Posting previously updated zero
voucher rows silently. These are fixed. A non-zero document cannot be saved
successfully with these configurations under the current voucher service:
the original missing-voucher creation therefore still requires server-version,
timestamp and, if available, audit/log evidence. A same-day creation date alone
does not prove that valid accounts existed at stock-save time.

No new columns or migrations. Deploy the changed PHP classes and Blade view
together, refresh deployment autoload files as usual, run `php artisan view:clear`,
and reload PHP workers/OPcache through the normal deployment process.
Verify the deployed controller calls `InventoryVoucherService::sync` on save.
No deployment, production connection or historical writes were performed locally.

1. In each document branch's configuration form, set two appropriate, distinct
   company Level-4 accounts. Positive adjustments debit the configured debit
   account and credit the configured credit account. Negative amounts reverse
   the accounts and store positive debit/credit values. Blank pairs are allowed
   for unused branches; non-zero stock saves require a complete valid pair.
   Existing same-account rows, including owner 19 target 20, must be corrected
   or cleared before that configuration can be saved.
2. The unposted SA-0000004 can be saved again after correcting its configuration.
   For historical records, first run the read-only command on the intended ERP
   environment (defaults to only the three reported IDs):

   ```sh
   php artisan inventory:repair-sa-vouchers --business=1 --company=1
   ```

   Output includes document and configuration timestamps, mapping ID, signed
   amount, proposed accounts and readiness/block reason. It performs no writes
   and does not allocate voucher IDs. Current timestamps cannot reconstruct
   past account values; earlier configuration saves deleted/recreated rows.
3. Only after reviewing the output and authorizing the particular historical
   record, an operator can explicitly apply a repair:

   ```sh
   php artisan inventory:repair-sa-vouchers --business=1 --company=1 --stock=41107126082118 --apply
   ```

   Each explicit repair locks and rechecks the document in a transaction, creates
   exactly two entries, preserves document/staging status, and records an
   application log entry. Existing voucher rows or an existing master link are
   never overwritten by this command. Repeating it does not create duplicates.
   Zero amounts and cancelled documents are not repaired. Current configuration
   is used, so the selected accounts require historical review by the operator.

Local verification uses disposable SQLite and a synthetic Chrome fixture, not
Oracle or an authenticated production session. With 18 rows and 1,000 accounts:

| Measurement | Before | After |
|---|---:|---:|
| Configuration controller queries | 9 | 5 |
| Chart-account queries | 4 | 1 |
| Controller median, SQLite fixture | 7.64 ms | 2.75 ms |
| Branch table HTML bytes | 74,019,176 | 436,382 |
| Branch table option nodes, all fields selected | 378,378 | 756 |
| Blade compile/render median | 1,363.29 ms | 2.12 ms |
| Initial branch Select2 setup, Chrome sample | 4,719.5 ms | 1.2 ms |

The shared account JSON adds about 45 KB for this fixture. Global dropdowns,
layout, middleware, Oracle latency and production network time are not included
in the branch-render figures. Chrome checks covered search, selection, clear,
and preserving an untouched selection. These are local samples, not a production
latency guarantee. Reproduce PHP measurements with:

```sh
php tests/benchmark-configuration.php
php tests/benchmark-configuration.php --html
```

`--html` writes before/after browser fixtures to the OS temporary directory using
the repository's Select2 bundle. The benchmark baseline is `git show HEAD` and
therefore must run before committing these changes to compare the old version.
