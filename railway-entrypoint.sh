#!/bin/sh
set -eu

if [ "${RAILWAY_VOLUME_MOUNT_PATH:-}" != /data ] || [ ! -d /data ]; then
  echo 'Attach a Railway volume to this web service at /data before starting CiviCRM.' >&2
  exit 1
fi

umask 027
for dir in private public ext; do
  dest="/data/$dir"
  if [ -L "$dest" ] || { [ -e "$dest" ] && [ ! -d "$dest" ]; }; then
    echo "Expected a real directory at $dest; refusing to overwrite it." >&2
    exit 1
  fi
  if [ ! -d "$dest" ]; then
    stage=$(mktemp -d "/data/.civicrm-$dir.XXXXXX")
    cp -a "/opt/civicrm-volume-seed/$dir/." "$stage/"
    chown www-data:www-data "$stage"
    if [ "$dir" = private ]; then chmod 0750 "$stage"; fi
    mv -T "$stage" "$dest"
  fi
  if ! runuser -u www-data -- test -w "$dest"; then
    echo "CiviCRM's www-data user cannot write to $dest." >&2
    exit 1
  fi
done

exec civicrm-docker-entrypoint "$@"
