#!/bin/sh
set -eu
case "$PUBLIC_HOST" in
    ''|*[!a-z0-9.-]*) exit 1 ;;
esac
case "$ARENA_SSE" in
    true|false) ;;
    *) exit 1 ;;
esac
envsubst '$PUBLIC_HOST $ARENA_SSE' < /etc/arena.conf > /tmp/nginx.conf
exec nginx -c /tmp/nginx.conf -g 'daemon off;'
