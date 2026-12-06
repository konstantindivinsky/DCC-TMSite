#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
export PATH="$PATH:/usr/sbin:/sbin"
# Never connect to an installed service or modify host configuration.
# A skipped integration check is NOT evidence of schema compatibility.
for executable in mariadb-install-db mariadbd mariadb; do
    if ! command -v "$executable" >/dev/null 2>&1; then
        echo "::warning::MariaDB integration REQUIRED but NOT RUN: missing $executable; database acceptance remains open."
        exit 1
    fi
done
if [ "$(id -u)" -eq 0 ]; then
    echo "::warning::MariaDB integration REQUIRED but NOT RUN: requires unprivileged runner user."
    exit 1
fi
umask 077
tmp=$(mktemp -d /tmp/tm-db.XXXXXXXX)
pid=''
cleanup() {
    if [ -n "$pid" ]; then
        kill "$pid" 2>/dev/null || true
        wait "$pid" 2>/dev/null || true
    fi
    rm -rf -- "$tmp"
}
trap cleanup EXIT
trap 'exit 130' INT TERM
mariadb-install-db --no-defaults --datadir="$tmp/data" --auth-root-authentication-method=normal --skip-test-db >"$tmp/init.log" 2>&1 || { cat "$tmp/init.log"; exit 1; }
mariadbd --no-defaults --datadir="$tmp/data" --socket="$tmp/db.sock" --pid-file="$tmp/db.pid" --skip-networking --skip-log-bin --innodb-buffer-pool-size=64M --log-error="$tmp/server.log" &
pid=$!
db=(mariadb --no-defaults --protocol=SOCKET --socket="$tmp/db.sock" --user=root --batch --skip-column-names)
ready=0
for i in {1..60}; do
    if "${db[@]}" -e 'SELECT 1' >/dev/null 2>&1; then ready=1; break; fi
    kill -0 "$pid" 2>/dev/null || break
    sleep .25
done
if [ "$ready" != 1 ]; then cat "$tmp/server.log" 2>/dev/null || true; exit 1; fi
"${db[@]}" -e 'SELECT VERSION(); CREATE DATABASE tm_ci_sandbox;'
"${db[@]}" tm_ci_sandbox < database/schema/001-commerce-sandbox.sql
"${db[@]}" tm_ci_sandbox < database/schema/002-notification-ledger.sql
"${db[@]}" tm_ci_sandbox < database/schema/003-payment-generation.sql
"${db[@]}" tm_ci_sandbox < database/schema/004-fulfillment-generation.sql
"${db[@]}" tm_ci_sandbox < database/schema/005-product-catalog.sql
run() { "${db[@]}" tm_ci_sandbox -e "$1"; }
reject() {
    local stmt=$1 code=$2 result
    if result=$(run "$stmt" 2>&1); then
        echo "Expected database rejection: $stmt"; exit 1
    fi
    if ! grep -Eq "ERROR ${code} " <<<"$result"; then
        echo "Unexpected rejection: $result"; exit 1
    fi
}
run "INSERT INTO tm_orders(id,guest_token_hash,currency,subtotal_minor,shipping_minor,tax_minor,total_minor) VALUES ('o1',UNHEX(SHA2('test-one',256)),'USD',3499,699,0,4198),('o2',UNHEX(SHA2('test-two',256)),'USD',3499,699,0,4198);
INSERT INTO tm_order_lines VALUES ('o1','blackout','Blackout',3499,1,3499);
INSERT INTO tm_stock VALUES ('blackout',3,0);
INSERT INTO tm_payment_attempts(id,order_id,provider,environment,merchant_id,currency,amount_minor,provider_order_id,capture_id,create_key,capture_key,status) VALUES ('p1','o1','paypal','sandbox','merchant','USD',4198,'provider1','capture1','create1','capture-key1','captured');
INSERT INTO tm_payment_events(provider,environment,event_id,event_type,verified_at) VALUES ('paypal','sandbox','event1','capture.completed',CURRENT_TIMESTAMP(6));"
reject "UPDATE tm_orders SET total_minor=1 WHERE id='o2'" 4025
reject "UPDATE tm_orders SET fulfillment_status='queued' WHERE id='o2'" 4025
reject "INSERT INTO tm_order_lines VALUES ('o2','bad','Bad',3499,1,1)" 4025
reject "UPDATE tm_stock SET reserved=4 WHERE sku='blackout'" 4025
reject "INSERT INTO tm_payment_attempts(id,order_id,provider,environment,merchant_id,currency,amount_minor,create_key,capture_key) VALUES ('p2','o2','paypal','sandbox','merchant','USD',1,'create2','capture-key2')" 1452
reject "INSERT INTO tm_payment_attempts(id,order_id,provider,environment,merchant_id,currency,amount_minor,create_key,capture_key) VALUES ('p2','o2','paypal','live','merchant','USD',4198,'create2','capture-key2')" 4025
reject "INSERT INTO tm_payment_attempts(id,order_id,provider,environment,merchant_id,currency,amount_minor,provider_order_id,capture_id,create_key,capture_key,status) VALUES ('p2','o2','paypal','sandbox','merchant','USD',4198,'provider2','capture1','create2','capture-key2','captured')" 1062
reject "INSERT INTO tm_payment_events(provider,environment,event_id,event_type,verified_at) VALUES ('paypal','sandbox','event1','capture.completed',CURRENT_TIMESTAMP(6))" 1062
reject "INSERT INTO tm_refunds(id,attempt_id,provider,environment,currency,amount_minor,request_key) VALUES ('r1','p1','stripe','sandbox','USD',100,'refund1')" 1452
run "START TRANSACTION; UPDATE tm_stock SET reserved=1 WHERE sku='blackout'; INSERT INTO tm_reservations VALUES ('o1','blackout',1,DATE_ADD(CURRENT_TIMESTAMP(6), INTERVAL 15 MINUTE),'reserved'); ROLLBACK;"
test "$(run "SELECT reserved FROM tm_stock WHERE sku='blackout'")" = 0
test "$(run "SELECT COUNT(*) FROM tm_reservations")" = 0
echo "MariaDB schema integration checks passed (isolated disposable socket-only server)."

php tests/mariadb-orders.php "$tmp/db.sock"

php tests/mariadb-notifications.php "$tmp/db.sock"

php tests/mariadb-payments.php "$tmp/db.sock"

php tests/mariadb-settlement.php "$tmp/db.sock"

php tests/mariadb-catalog.php "$tmp/db.sock"
