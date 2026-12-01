#!/bin/bash
# Sync database and uploads between environments
# Based on https://discourse.roots.io/t/leveraging-wp-cli-aliases-in-your-wordpress-development-workflow/8414/12

# Where each environment lives is site-specific: see sync.config.sh, which the
# template never changes.
source "$(dirname "$0")/sync.config.sh"

# Drop a .sql / .sql.gz / .tar.gz dump in here to import it instead of a live
# wp-cli export from the source environment.
DB_IMPORTS_DIR=".db-imports"
TEMP_SQL="./temp_export_import.sql"

# A failed export in a pipeline must fail the pipeline, or a half-written dump
# would be imported over a freshly reset database.
set -o pipefail
# The temp dump holds password hashes; never leave it behind.
trap 'rm -f "$TEMP_SQL"' EXIT

FROM=$1
TO=$2

# Resolve the real host from a site value (rsync remote, URL, bare domain, or
# local path) so the confirmation banner shows where data is actually going.
extract_host() {
  local target="$1"

  # rsync remote format: user@host:/path
  if [[ "$target" == *"@"*":"* ]]; then
    local remote="${target#*@}"
    echo "${remote%%:*}"
    return
  fi

  # URL format: scheme://host[:port][/path]
  if [[ "$target" == *"://"* ]]; then
    local without_scheme="${target#*://}"
    local host_port="${without_scheme%%/*}"
    echo "${host_port%%:*}"
    return
  fi

  # Bare hostname/domain (no path separator)
  if [[ "$target" != */* ]]; then
    echo "$target"
    return
  fi

  # Local filesystem path
  echo "localhost"
}

case "$1-$2" in
  dev-prod)     DIR="up";   FROMSITE=$DEVSITE;  FROMDIR=$DEVDIR;  TOSITE=$PRODSITE; TODIR=$PRODDIR; ;;
  dev-staging)  DIR="up";   FROMSITE=$DEVSITE;  FROMDIR=$DEVDIR;  TOSITE=$STAGSITE; TODIR=$STAGDIR; ;;
  prod-dev)     DIR="down"; FROMSITE=$PRODSITE; FROMDIR=$PRODDIR; TOSITE=$DEVSITE;  TODIR=$DEVDIR; ;;
  staging-dev)  DIR="down"; FROMSITE=$STAGSITE; FROMDIR=$STAGDIR; TOSITE=$DEVSITE;  TODIR=$DEVDIR; ;;
  *) echo "usage: $0 dev prod | dev staging | prod dev | staging dev" && exit 1 ;;
esac

# Every direction is available; which ones work depends on what the site has
# filled in.
if [[ -z "$FROMSITE" || -z "$TOSITE" || -z "$FROMDIR" || -z "$TODIR" ]]; then
  echo "The '$1' or '$2' environment isn't configured in sync.config.sh."
  exit 1
fi

FROM_SITE_HOST=$(extract_host "$FROMSITE")
TO_SITE_HOST=$(extract_host "$TOSITE")
FROM_UPLOAD_HOST=$(extract_host "$FROMDIR")
TO_UPLOAD_HOST=$(extract_host "$TODIR")

echo "=============================================================="
echo "WARNING: verify sync endpoints before continuing"
echo "  DB sync:      $FROM -> $TO"
echo "    from site:  $FROMSITE ($FROM_SITE_HOST)"
echo "    to site:    $TOSITE ($TO_SITE_HOST)"
echo "  Upload sync:  $FROMDIR ($FROM_UPLOAD_HOST) -> $TODIR ($TO_UPLOAD_HOST)"
echo "=============================================================="

# Offer the newest local dump, if there is one.
USE_LOCAL_DB="n"
LATEST_DB=$(ls -t "$DB_IMPORTS_DIR"/*.sql "$DB_IMPORTS_DIR"/*.gz 2>/dev/null | head -n 1)
if [[ -n "$LATEST_DB" ]]; then
  echo ""
  echo "Local database dump found:"
  echo "  $(basename "$LATEST_DB") (modified: $(date -r "$LATEST_DB" "+%Y-%m-%d %H:%M"))"
  read -r -p "Import this file instead of exporting from @$FROM? [y/N] " USE_LOCAL_DB
fi

read -r -p "Reset the $TO database and sync $DIR from $FROM? [y/N] " response

# Overwriting anything but the local site: make the operator name the target.
if [[ "$response" =~ ^([yY][eE][sS]|[yY])$ && "$TO" != "dev" ]]; then
  read -r -p "This overwrites the $TO database. Type its hostname ($TO_SITE_HOST) to confirm: " confirm_host
  if [[ "$confirm_host" != "$TO_SITE_HOST" ]]; then
    echo "Hostname did not match; database sync cancelled."
    response="n"
  fi
fi
read -r -p "Sync the uploads folder? [y/N] " uploads

# Write the source database to $TEMP_SQL: the chosen local dump, or a live export.
# PHP warnings and the MariaDB 10.6+ sandbox directive are stripped either way,
# since wp db import rejects both.
prepare_sql() {
  if [[ "$USE_LOCAL_DB" =~ ^([yY][eE][sS]|[yY])$ ]]; then
    echo "Using local dump: $(basename "$LATEST_DB")" >&2
    if [[ "$LATEST_DB" == *.tar.gz ]]; then
      local inner
      inner=$(tar -tzf "$LATEST_DB" | grep '\.sql$' | head -n 1)
      [[ -n "$inner" ]] || { echo "Error: no .sql file inside $LATEST_DB" >&2; return 1; }
      tar -xzOf "$LATEST_DB" "$inner"
    elif [[ "$LATEST_DB" == *.gz ]]; then
      gunzip -c "$LATEST_DB"
    else
      cat "$LATEST_DB"
    fi
  else
    echo "Exporting db from @$FROM" >&2
    wp "@$FROM" db export --path=web/wp - 2>/dev/null
  fi | grep -v -E '^(PHP )?(Deprecated|Warning|Notice):|^/\*M!999999' > "$TEMP_SQL"
}

if [[ "$response" =~ ^([yY][eE][sS]|[yY])$ ]]; then
  echo "Backing up $TO db" &&
  wp "@$TO" db export "${TO}-backup-$(date +%Y%m%d_%H%M%S).sql" --path=web/wp &&
  prepare_sql &&
  # A live export ends with this line; without it the dump is incomplete.
  # (Local dumps may come from other tools, so they aren't held to it.)
  { [[ "$USE_LOCAL_DB" =~ ^([yY][eE][sS]|[yY])$ ]] || tail -n 5 "$TEMP_SQL" | grep -q "Dump completed" || { echo "Error: export looks incomplete; $TO was not touched."; false; }; } &&
  echo "Resetting $TO db" &&
  wp "@$TO" db reset --yes --path=web/wp &&
  echo "Importing into @$TO" &&
  wp "@$TO" db import - --path=web/wp < "$TEMP_SQL" &&
  echo "Modifying $TO db" &&
  wp "@$TO" search-replace "$FROMSITE" "$TOSITE" --all-tables --precise --recurse-objects --skip-columns=guid --path=web/wp
fi
if [[ "$uploads" =~ ^([yY][eE][sS]|[yY])$ ]]; then
  rsync -az --progress "$FROMDIR" "$TODIR"
fi
