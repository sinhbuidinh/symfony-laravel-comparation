# Customer and vehicle profiles

[Requirement 01](../../requirements/01-customer-vehicle.md) covers the [Symfony module](../../../apps/symfony/src/Workshop/) and [Laravel module](../../../apps/laravel/src/Workshop/). The migration started from `35d9c7f` with Symfony FrameworkBundle 7.4.27 and Laravel Framework 13.46.0.

## HTTP contract

Admins, managers and receptionists have access. Mechanics cannot use these routes. Existing policies and the Symfony voter remain in place pending Identity migration.

| Route under /api | Reads | Writes |
|---|---|---|
| /customers | GET searches name or email by case-insensitive substring | POST creates a customer |
| /customers/{id} | GET returns one customer | PATCH edits name, email or phone |
| /customers/{id}/vehicles | GET lists only this owner's vehicles | POST assigns the new vehicle to the path owner |
| /vehicles/{id} | GET returns one vehicle | PATCH edits plate_number, make, model or year |

Customer responses contain id, name, email and phone. Vehicles expose id, customer_id, plate_number, make, model and year. Lists use ascending id and return data and meta (page, per_page, total). Missing records return 404, invalid edits 422 and normalized duplicates 409. POST returns 201.

## Implementation

| Concern | Symfony | Laravel |
|---|---|---|
| Route action | ApiAction uses Controller::method | ApiAction uses Controller@method |
| Wiring | services.yaml aliases WorkshopRepositoryInterface and autowires the commands and controller | WorkshopProvider binds the interface and the container resolves the commands and controller |
| Connection | Repository opens a PostgreSQL connection from environment settings | Repository uses the framework connection's PDO |

Both controllers decode JSON and query parameters via ProfileInput. ProfileCommands applies plain PHP ProfileRules before writes. The application repository contract exposes explicit detail, search, owner list and write methods. The SQL adapter projects public columns, updates only supplied fields and translates unique and foreign key failures. A change to accepted plate syntax belongs in ProfileRules. A change to page ordering belongs in the repository.

### Transaction boundaries

Booking, WorkOrder and Accounts call the two static ProfileLookup queries directly from their database adapters. This deliberate infrastructure dependency lets them pass their current PDO connection and retain mechanic share locks until the caller commits. Booking owns scheduling and overlap checks. Login and session SQL still check mechanic activity in the same statement as credentials or session validity. Invoice generation and notification delivery retain their own customer and vehicle projections for billing and recipient resolution.

## Verification

Run `sh scripts/test-symfony.sh`, `sh scripts/test-laravel.sh` and `sh scripts/contract-tests.sh` from the repository root. The last command checks readiness and liveness only. The baseline passed with 97.48% Symfony and 97.75% Laravel line coverage.

The [Symfony tests](../../../apps/symfony/tests/WorkshopTest.php) and [Laravel tests](../../../apps/laravel/tests/WorkshopTest.php) use the same scenario names. Unless indicated otherwise, each row runs in `test_customer_and_vehicle_lifecycle` with two customers, randomized email and plate values and owner-scoped Honda City records.

| Scenario | Phases | Evidence |
|---|---|---|
| 01-01 | 1–3 | Malformed email, lowercase storage and duplicate creation and patch |
| 01-02 | 2–3, 6 | Equivalent plate conflict and assertPlateContention with two PostgreSQL sessions and a 250 ms lock timeout |
| 01-03 | 3 | Missing owner and rejected customer_id edit |
| 01-04 | 2–3 | Unchanged detail after rejected edits and test_profile_rules_preserve_omissions_and_reject_null |
| 01-05 | 4 | Filtered customer page, second vehicle page, empty other owner list and public fields |
| 01-06 | 5–6 | Ownership checks, restricted deletion rolled back in a transaction, test_booking_lifecycle and test_mechanic_registration_and_session_restrictions |

Symfony debug:router and direct inspection of Laravel's bootstrapped router confirmed all four controller actions. Laravel's route:list could not detect the application namespace. Direct container resolution confirmed the provider binding.

Phase 7 complete on the working tree based on 35d9c7f. Both suites passed scenarios 01-01 through 01-06 with 31 tests and 564 assertions each. Symfony reached 97.43% line coverage and Laravel 97.70%. Both passed formatting, static analysis and health checks. Checks ran at baseline and after the combined migration. Clear the Symfony test and prod caches before running the suites on reused containers. No outstanding Workshop blockers. Pricing follows.
