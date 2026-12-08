#!/bin/sh
set -eu
python3 /usr/local/lib/pob-broker.py &
exec apache2-foreground
