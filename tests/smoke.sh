#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
tmp=$(mktemp -d)
port=$(php -r '$s=stream_socket_server("tcp://127.0.0.1:0",$e,$m); echo substr(strrchr(stream_socket_get_name($s,false),":"),1);')
php -S "127.0.0.1:$port" -t public >"$tmp/server.log" 2>&1 &
pid=$!
trap 'kill "$pid" 2>/dev/null || true; rm -rf "$tmp"' EXIT
base="http://127.0.0.1:$port/"
for i in {1..30}; do if curl -fsS "$base" > /dev/null 2>&1; then break; fi; sleep .2; done
for page in home fragrances discovery-kit cart checkout confirmation about contact shipping privacy terms account search; do
 curl -fsS "$base?page=$page" > /dev/null
done
curl -fsS -c "$tmp/cookie" "$base?page=product&id=blackout" > "$tmp/product"
grep -q 'Blackout' "$tmp/product"
csrf=$(sed -n 's/.*name="csrf" value="\([^"]*\)".*/\1/p' "$tmp/product" | head -1)
test -n "$csrf"
test "$(curl -sS -o /dev/null -w '%{http_code}' -b "$tmp/cookie" -d 'action=add&id=blackout&csrf=wrong' "$base?page=cart")" = 403
test "$(curl -sS -o /dev/null -w '%{http_code}' -b "$tmp/cookie" --data-urlencode "csrf=$csrf" -d 'action=add&id=bad' "$base?page=cart")" = 400
curl -fsS -b "$tmp/cookie" -d "csrf=$csrf&action=add&id=blackout" "$base?page=cart" >/dev/null
curl -fsS -b "$tmp/cookie" "$base?page=cart" > "$tmp/cart"
grep -Fq '$34.99' "$tmp/cart"
curl -fsS -b "$tmp/cookie" -d "csrf=$csrf&action=update&id=blackout&quantity=2" "$base?page=cart" >/dev/null
curl -fsS -b "$tmp/cookie" "$base?page=checkout" > "$tmp/checkout"
grep -Fq '$69.98' "$tmp/checkout"
grep -q 'Ordering is disabled' "$tmp/checkout"
test "$(curl -sS -o /dev/null -w '%{http_code}' -b "$tmp/cookie" -d "csrf=$csrf&action=update&id=blackout&quantity=11" "$base?page=cart")" = 400
curl -fsS -b "$tmp/cookie" -d "csrf=$csrf&action=remove&id=blackout" "$base?page=cart" >/dev/null
curl -fsS -b "$tmp/cookie" "$base?page=cart" | grep -q 'Your bag is empty'
test "$(curl -sS -o /dev/null -w '%{http_code}' "$base?page=product&id=nonexistent")" = 404
echo 'Storefront smoke tests passed.'
