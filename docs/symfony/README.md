# Symfony workshop API

Use [the Postman collection](symfony.postman_collection.json) or run the cURL examples below. Both use http://127.0.0.1:8080. The workshop is the application itself. Its customer and vehicle routes manage profiles and cars. There is no separate workshop registration endpoint.

## One-time local setup

From the repository root in Git Bash or Bash, start the stack if needed.

```bash
test -f .env || sh scripts/init.sh
docker compose up -d --build --wait
```

Load [the demo catalogue](../api/demo.sql) once per fresh Symfony database. Repeating this command keeps the existing demo records. It stops if the reserved IDs conflict. Services and mechanics currently have no creation endpoints.

```bash
docker compose exec -T symfony-db psql -v ON_ERROR_STOP=1 -U symfony -d symfony < docs/api/demo.sql
```

In PowerShell, use this equivalent seed command.

```powershell
Get-Content -Raw docs/api/demo.sql | docker compose exec -T symfony-db psql -v ON_ERROR_STOP=1 -U symfony -d symfony
```

## Run in Postman

1. In the desktop app, select **Import** and choose `docs/symfony/symfony.postman_collection.json`.
2. Open **Symfony Workshop API** and choose **Run collection**. Keep all 32 requests in order. The collection supplies the local demo approval token.
3. All checks should pass, including expected conflicts at steps 14 and 31 and denied approval at step 24. To send requests individually, start at step 1 and follow the same order. Avoid environment variables that override collection variables.
4. To share changes, select the collection menu, choose **Export**, and save as Collection v2.1.

Each run creates a unique customer and plate, then leaves a cancelled booking and its history. If interrupted after creation, send step 17 using the saved booking ID before restarting. For a new time window, edit `start`, `end` and `later` together in the collection. Use increasing UTC timestamps. Adjacent intervals can share an endpoint.

## Work orders in Postman

Apply migrations with `docker compose exec symfony php bin/console doctrine:migrations:migrate --no-interaction` and rerun the demo seed above before importing the updated collection. Use the demo token only locally.

Steps 19-32 use the vehicle from step 5. The booking was cancelled, so step 19 creates a walk-in order. To link an active booking, add booking_id to the creation body before cancelling that booking. Successful writes save workOrderId and workOrderVersion. See the [transition matrix](../implementation/work-order-matrix.md) for exception paths and required fields.

The run stops at WAITING_FOR_PAYMENT. To simulate billing locally, replace 123 with workOrderId and execute the following in the project shell.

~~~bash
docker compose exec -T symfony-db psql -U symfony -d symfony -c "INSERT INTO work_order_paid_invoices(work_order_id, invoice_ref) VALUES (123, 'demo-123')"
~~~

Duplicate step 31 outside the collection and change its expected response to 200. Send it once to complete the order. Step 20 now returns COMPLETED. The original step 32 assertion covers the pre-payment history.

## Run with cURL

Use Bash or Git Bash with curl and jq. Run the blocks in order in one shell. The create requests capture IDs with jq. The numbers in the headings are expected HTTP statuses. To import all requests into Postman with variable handling, use the JSON collection above.

```bash
baseUrl=http://127.0.0.1:8080
serviceId=900001
mechanicId=900001
start=2031-05-06T09:00:00Z
end=2031-05-06T10:00:00Z
later=2031-05-06T11:00:00Z
runId=$(date +%s)$RANDOM
```

### 1. Create customer profile (201)

```bash
response=$(curl -sS -X POST "$baseUrl/api/customers" -H "Content-Type: application/json" -d "{\"name\": \"Alex Demo\",\"email\": \"alex.$runId@example.org\",\"phone\": \"0812345678\"}")
echo "$response"
customerId=$(echo "$response" | jq -er .id)
```

### 2. Read profile (200)

```bash
curl -sS -X GET "$baseUrl/api/customers/$customerId"
```

### 3. Update profile (200)

```bash
curl -sS -X PATCH "$baseUrl/api/customers/$customerId" -H "Content-Type: application/json" -d "{\"phone\": \"0899999999\"}"
```

### 4. Find customer (200)

```bash
curl -sS -X GET "$baseUrl/api/customers?q=$runId"
```

### 5. Register vehicle (201)

```bash
response=$(curl -sS -X POST "$baseUrl/api/customers/$customerId/vehicles" -H "Content-Type: application/json" -d "{\"plate_number\": \"DM$runId\",\"make\": \"Honda\",\"model\": \"City\",\"year\": 2020}")
echo "$response"
vehicleId=$(echo "$response" | jq -er .id)
```

### 6. List customer vehicles (200)

```bash
curl -sS -X GET "$baseUrl/api/customers/$customerId/vehicles"
```

### 7. Read vehicle (200)

```bash
curl -sS -X GET "$baseUrl/api/vehicles/$vehicleId"
```

### 8. Update vehicle (200)

```bash
curl -sS -X PATCH "$baseUrl/api/vehicles/$vehicleId" -H "Content-Type: application/json" -d "{\"year\": 2021}"
```

### 9. Check free slot (200)

```bash
curl -sS -X GET "$baseUrl/api/mechanics/$mechanicId/availability?starts_at=$start&ends_at=$end"
```

### 10. Create booking (201)

```bash
response=$(curl -sS -X POST "$baseUrl/api/bookings" -H "Content-Type: application/json" -d "{\"customer_id\": $customerId,\"vehicle_id\": $vehicleId,\"service_id\": $serviceId,\"mechanic_id\": $mechanicId,\"starts_at\": \"$start\",\"ends_at\": \"$end\"}")
echo "$response"
bookingId=$(echo "$response" | jq -er .id)
```

### 11. Read booking (200)

```bash
curl -sS -X GET "$baseUrl/api/bookings/$bookingId"
```

### 12. Search active bookings (200)

```bash
curl -sS -X GET "$baseUrl/api/bookings?customer_id=$customerId&mechanic_id=$mechanicId&status=active&page=1&per_page=10"
```

### 13. Check occupied slot (200)

```bash
curl -sS -X GET "$baseUrl/api/mechanics/$mechanicId/availability?starts_at=$start&ends_at=$end"
```

### 14. Reject double booking (409)

```bash
curl -sS -X POST "$baseUrl/api/bookings" -H "Content-Type: application/json" -d "{\"customer_id\": $customerId,\"vehicle_id\": $vehicleId,\"service_id\": $serviceId,\"mechanic_id\": $mechanicId,\"starts_at\": \"$start\",\"ends_at\": \"$end\"}"
```

### 15. Move booking one hour later (200)

```bash
curl -sS -X POST "$baseUrl/api/bookings/$bookingId/reschedule" -H "Content-Type: application/json" -d "{\"starts_at\": \"$end\",\"ends_at\": \"$later\",\"reason\": \"Customer requested a later time\"}"
```

### 16. Verify original slot is free (200)

```bash
curl -sS -X GET "$baseUrl/api/mechanics/$mechanicId/availability?starts_at=$start&ends_at=$end"
```

### 17. Cancel booking (200)

```bash
curl -sS -X POST "$baseUrl/api/bookings/$bookingId/cancel" -H "Content-Type: application/json" -d "{\"reason\": \"Demo completed\"}"
```

### 18. Verify new slot is free (200)

```bash
curl -sS -X GET "$baseUrl/api/mechanics/$mechanicId/availability?starts_at=$end&ends_at=$later"
```
