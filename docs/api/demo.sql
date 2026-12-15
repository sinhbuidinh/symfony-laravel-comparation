BEGIN;
-- Local Postman fixture only. Never load this credential in production.
INSERT INTO work_order_approvers (actor_id, token_hash)
VALUES (900001, encode(sha256('local-work-order-demo'::bytea), 'hex'))
ON CONFLICT DO NOTHING;
INSERT INTO services (id, code, name, base_price) OVERRIDING SYSTEM VALUE
VALUES (900001, 'DEMO-INSPECT', 'Demo inspection', 50)
ON CONFLICT DO NOTHING;
INSERT INTO mechanics (id, name) OVERRIDING SYSTEM VALUE
VALUES (900001, 'Demo mechanic')
ON CONFLICT DO NOTHING;

DO $$
BEGIN
    IF NOT EXISTS (SELECT FROM services WHERE id = 900001 AND code = 'DEMO-INSPECT' AND active)
        OR NOT EXISTS (SELECT FROM mechanics WHERE id = 900001 AND name = 'Demo mechanic' AND active)
    THEN
        RAISE EXCEPTION 'Demo IDs or code already in use, or demo records inactive. Check the local catalogue.';
    END IF;
END $$;
COMMIT;
