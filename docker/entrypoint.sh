#!/bin/sh
set -e

if [ ! -s /keys/app ]; then
  php -r 'echo "base64:".base64_encode(random_bytes(32));' > /keys/app
fi
APP_KEY="$(cat /keys/app)"
export APP_KEY

exec "$@"
