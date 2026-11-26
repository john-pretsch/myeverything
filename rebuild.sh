#!/usr/bin/env bash
# Rebuild and redeploy the Next.js frontend (run as root, from anywhere).
# API (Laravel) changes need no rebuild; run this after any change under web/
# or to web/.env.production.local (NEXT_PUBLIC_* is inlined at build time).
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

chown -R www-data:www-data "$ROOT"

cd "$ROOT/web"
rm -rf .next/dev
sudo -u www-data npm run build

systemctl restart myeverything-web
sleep 3
curl -fsS -o /dev/null -w "myeverything.jepflow.io/ -> HTTP %{http_code}\n" https://myeverything.jepflow.io/
