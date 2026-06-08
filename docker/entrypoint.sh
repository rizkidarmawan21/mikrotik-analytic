#!/bin/sh
set -eu

php scripts/init_db.php

exec "$@"
