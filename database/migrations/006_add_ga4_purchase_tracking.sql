-- Step 8: Persist GA4 purchase event emission timestamp on orders
-- Ensures server-side, refresh-proof, and concurrency-safe idempotency
-- so verified paid orders emit the GA4 purchase event at most once.

ALTER TABLE orders
    ADD COLUMN ga4_purchase_sent_at DATETIME NULL AFTER order_status;
