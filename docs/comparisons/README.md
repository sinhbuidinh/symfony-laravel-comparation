# One operation in Laravel and Symfony

Each example follows one business operation through this repository. The two apps keep separate copies of the PHP code. The links open the corresponding implementations. The suggested checks describe expected behavior.

| Domain | Operation |
|---|---|
| [01-customer-vehicle](../architecture/comparisons/01-customer-vehicle.md) | [Add a vehicle to a customer](#add-a-vehicle-to-a-customer) |
| [02-booking](../architecture/comparisons/02-booking.md) | [Reschedule a booking](#reschedule-a-booking) |
| [03-work-order](../architecture/comparisons/03-work-order.md) | [Transition a work order](#transition-a-work-order) |
| [04-pricing-invoice](../architecture/comparisons/04-pricing-invoice.md) | [Generate an invoice and calculate its price](#generate-an-invoice-and-calculate-its-price) |
| [05-inventory](../architecture/comparisons/05-inventory.md) | [Reserve stock](#reserve-stock) |
| [06-notification](../architecture/comparisons/06-notification.md) | [Consume a notification](#consume-a-notification) |
| [07-security](../architecture/comparisons/07-security.md) | [Authorize a mechanic viewing an order](#authorize-a-mechanic-viewing-an-order) |
| [08-import-export](../architecture/comparisons/08-import-export.md) | [Upload inventory and stream a CSV export](#upload-inventory-and-stream-a-csv-export) |

## Reading the HTTP examples

Laravel uses [Controller@method](../../apps/laravel/src/Bootstrap/Http/ApiAction.php) and `Illuminate\Http\Request`. Symfony uses [Controller::method](../../apps/symfony/src/Bootstrap/Http/ApiAction.php) and HttpFoundation's `Request`. Both use HttpFoundation responses. For example, the vehicle action calls `$request->getContent()` in both apps.

For database access, compare the [Laravel booking repository](../../apps/laravel/src/Booking/Infrastructure/Persistence/BookingRepository.php) with its [Symfony counterpart](../../apps/symfony/src/Booking/Infrastructure/Persistence/BookingRepository.php). Laravel obtains PDO through `DB::connection()->getPdo()`. Symfony constructs PDO from environment settings. Both run the booking SQL directly.

## Add a vehicle to a customer

On POST, the controller checks that the path owner exists, decodes the body with `ProfileInput` and passes the owner separately. A missing customer stops the call before the insert.

| Step | Laravel | Symfony |
|---|---|---|
| Entry | [WorkshopController::vehicles()](../../apps/laravel/src/Workshop/Presentation/Http/WorkshopController.php) | [WorkshopController::vehicles()](../../apps/symfony/src/Workshop/Presentation/Http/WorkshopController.php) |
| Command | [ProfileCommands::addVehicle()](../../apps/laravel/src/Workshop/Application/ProfileCommands.php) | [ProfileCommands::addVehicle()](../../apps/symfony/src/Workshop/Application/ProfileCommands.php) |
| Resolve `WorkshopRepositoryInterface` | [WorkshopProvider](../../apps/laravel/src/Workshop/Infrastructure/WorkshopProvider.php) binds it to `WorkshopRepository`. | [services.yaml](../../apps/symfony/config/services.yaml) aliases it to `WorkshopRepository`. |

**Suggested check** — Try the same valid payload with an unknown owner and expect 404.

## Reschedule a booking

The controller passes a callback that parses the new interval. Inside the repository transaction, the command restores the booking and checks that it is active before calling that callback. This order determines which error wins.

| Step | Laravel | Symfony |
|---|---|---|
| Entry | [BookingController::reschedule()](../../apps/laravel/src/Booking/Presentation/Http/BookingController.php) | [BookingController::reschedule()](../../apps/symfony/src/Booking/Presentation/Http/BookingController.php) |
| Command | [BookingCommands::reschedule()](../../apps/laravel/src/Booking/Application/BookingCommands.php) | [BookingCommands::reschedule()](../../apps/symfony/src/Booking/Application/BookingCommands.php) |
| Resolve `BookingRepositoryInterface` | [BookingProvider](../../apps/laravel/src/Booking/Infrastructure/BookingProvider.php) binds it to `BookingRepository`. | [services.yaml](../../apps/symfony/config/services.yaml) aliases it to `BookingRepository`. |

**Suggested check** — Try moving a cancelled booking and check that its original interval survives.

## Transition a work order

`transition()` delegates to `write()`, which passes the order ID, version, input, actor and reason to the command. Assignment uses the same helper but selects `AssignMechanic` instead.

| Step | Laravel | Symfony |
|---|---|---|
| Entry | [WorkOrderController::transition()](../../apps/laravel/src/WorkOrder/Presentation/Http/WorkOrderController.php) | [WorkOrderController::transition()](../../apps/symfony/src/WorkOrder/Presentation/Http/WorkOrderController.php) |
| Command | [TransitionWorkOrder::execute()](../../apps/laravel/src/WorkOrder/Application/TransitionWorkOrder.php) | [TransitionWorkOrder::execute()](../../apps/symfony/src/WorkOrder/Application/TransitionWorkOrder.php) |
| Resolve `WorkOrderStore` | [WorkOrderProvider](../../apps/laravel/src/WorkOrder/Infrastructure/WorkOrderProvider.php) binds it to `WorkOrderRepository`. | [services.yaml](../../apps/symfony/config/services.yaml) aliases it to `WorkOrderRepository`. |

**Suggested check** — Submit two transitions with the same version. Check that the stale write adds no history entry.

## Generate an invoice and calculate its price

The controller passes the order ID, actor ID and optional promotion. The command locks the order, prices its decoded estimate, inserts the invoice and reads it back in one transaction. The controller returns 201.

| Step | Laravel | Symfony |
|---|---|---|
| Entry | [InvoiceController::generate()](../../apps/laravel/src/Invoice/Presentation/Http/InvoiceController.php) | [InvoiceController::generate()](../../apps/symfony/src/Invoice/Presentation/Http/InvoiceController.php) |
| Command | [GenerateInvoice::execute()](../../apps/laravel/src/Invoice/Application/GenerateInvoice.php) | [GenerateInvoice::execute()](../../apps/symfony/src/Invoice/Application/GenerateInvoice.php) |
| Resolve `InvoiceStore` | [InvoiceProvider](../../apps/laravel/src/Invoice/Infrastructure/InvoiceProvider.php) binds it to `InvoiceRepository`. | [services.yaml](../../apps/symfony/config/services.yaml) aliases it to `InvoiceRepository`. |
| Pricing | [CalculatePrice::calculate()](../../apps/laravel/src/Pricing/Application/CalculatePrice.php) is resolved as a concrete dependency. | [CalculatePrice::calculate()](../../apps/symfony/src/Pricing/Application/CalculatePrice.php) is explicitly registered in YAML and injected into `GenerateInvoice`. |

Both calculators convert a supplied code with `PromotionCode::tryFrom()` and reject unknown codes before calling `PricingEngine`. A change to promotion validation belongs in both calculators. The invoice repository handles persistence.

**Suggested check** — Supply an unknown promotion and check that no invoice is inserted.

## Reserve stock

The route operation becomes a `StockOperation` in `StockCommand`. The command checks the idempotency key before locking the balance. For a new reservation, `StockMovementPolicy::deltas()` computes the held quantity.

| Step | Laravel | Symfony |
|---|---|---|
| Entry | [StockController::stock()](../../apps/laravel/src/Inventory/Presentation/Http/StockController.php) | [StockController::stock()](../../apps/symfony/src/Inventory/Presentation/Http/StockController.php) |
| Command | [ChangeStock::execute()](../../apps/laravel/src/Inventory/Application/Stock/ChangeStock.php) | [ChangeStock::execute()](../../apps/symfony/src/Inventory/Application/Stock/ChangeStock.php) |
| Resolve `StockRepositoryInterface` | [InventoryProvider](../../apps/laravel/src/Inventory/Infrastructure/InventoryProvider.php) binds it to `StockRepository`. | [services.yaml](../../apps/symfony/config/services.yaml) aliases it to `StockRepository`. |

**Suggested check** — Repeat the same reservation with the same key and verify the reserved quantity increases only once.

## Consume a notification

The `consume` branch loops while `consume($send)` returns true. Each call delegates to `ProcessMessage`. Both implementations pass delivery as a callback and obtain the outbox from the container.

| Step | Laravel | Symfony |
|---|---|---|
| Entry | [RunNotifications::run()](../../apps/laravel/src/Notification/Presentation/Console/RunNotifications.php) | [RunNotifications::run()](../../apps/symfony/src/Notification/Presentation/Console/RunNotifications.php) |
| Command | [ConsumeMessage::consume()](../../apps/laravel/src/Notification/Application/ConsumeMessage.php) | [ConsumeMessage::consume()](../../apps/symfony/src/Notification/Application/ConsumeMessage.php) |
| Resolve `Outbox` | [NotificationProvider](../../apps/laravel/src/Notification/Infrastructure/NotificationProvider.php) registers a singleton using `PostgresOutbox::connect()`. | [services.yaml](../../apps/symfony/config/services.yaml) uses `PostgresOutbox::connect()` as the service factory. |

**Suggested check** — Run the consumer against an empty queue and verify it exits without sending email.

## Authorize a mechanic viewing an order

For `ViewOrder`, both policies call `assigned()` with the current mechanic ID. The framework supplies the authenticated staff member and the route metadata used to identify the order.

| Step | Laravel | Symfony |
|---|---|---|
| Entry | [WorkshopPolicy::access()](../../apps/laravel/src/Identity/Infrastructure/Security/WorkshopPolicy.php) | [WorkshopPolicy::access()](../../apps/symfony/src/Identity/Infrastructure/Security/WorkshopPolicy.php) |
| Authorization | [AuthProvider](../../apps/laravel/src/Identity/Infrastructure/Security/AuthProvider.php) registers the policy with Gate. | [WorkshopVoter](../../apps/symfony/src/Identity/Infrastructure/Security/WorkshopVoter.php) delegates to the policy. |
| Action and ID | `$request->route()->getActionName()` and `$request->route('id')` | `$request->attributes->get('_controller')` and `$request->attributes->get('id')` |

**Suggested check** — Use the same mechanic account for an assigned and an unassigned order. Expect access only to the assigned order.

## Upload inventory and stream a CSV export

Both controllers read `file` from the request file bag, validate the CSV extension and 64 MiB limit, then pass the temporary path and original filename to the upload service. Success returns 202.

| Step | Laravel | Symfony |
|---|---|---|
| Entry | [InventoryCsvController::upload()](../../apps/laravel/src/Inventory/Presentation/Http/InventoryCsvController.php) | [InventoryCsvController::upload()](../../apps/symfony/src/Inventory/Presentation/Http/InventoryCsvController.php) |
| Command | [UploadInventory::upload()](../../apps/laravel/src/Inventory/Application/Import/UploadInventory.php) | [UploadInventory::upload()](../../apps/symfony/src/Inventory/Application/Import/UploadInventory.php) |
| Resolve `ImportBatchRepositoryInterface` | [InventoryProvider](../../apps/laravel/src/Inventory/Infrastructure/InventoryProvider.php) binds it to `ImportBatchRepository`. | [services.yaml](../../apps/symfony/config/services.yaml) aliases it to `ImportBatchRepository`. |
| Export | [ExportInventory::export()](../../apps/laravel/src/Inventory/Application/Export/ExportInventory.php) | [ExportInventory::export()](../../apps/symfony/src/Inventory/Application/Export/ExportInventory.php) |

For export, the same provider and YAML file map `InventoryExportSource` to `ImportBatchRepository` and `InventoryWriter` to `CsvWriter`. Both controllers return a `StreamedResponse` whose callback opens `php://output`. The export service passes `inventoryRows()` to the writer.

**Suggested check** — Check that a non-CSV upload is rejected and that export downloads `inventory.csv`.
