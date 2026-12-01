# Web server rules

Bedrock keeps `.env`, `vendor/` and config outside the web root, but a few things
inside `web/` should never be served. These rules can't ship in the repo because
each host owns its server config, so add them once per site.

## nginx

Inside the site's `server { }` block, before the PHP location:

```nginx
# Log files and Acorn's cache (compiled views, old logs)
location ~* \.log$ { deny all; }
location ^~ /app/cache/ { deny all; }

# No PHP execution from uploads
location ~* ^/app/uploads/.*\.php$ { deny all; }

# XML-RPC is disabled in WordPress (see mu-plugins/headless-hardening.php); skip PHP entirely
location = /wp/xmlrpc.php { deny all; }
```

## Apache (`web/.htaccess`, which is gitignored)

```apache
<FilesMatch "\.log$">
  Require all denied
</FilesMatch>
RedirectMatch 403 ^/app/cache/
RedirectMatch 403 ^/app/uploads/.*\.php$
RedirectMatch 403 ^/wp/xmlrpc\.php$
```

## One-off cleanup

Earlier versions of the template wrote logs inside the web root. After adding the
rules, delete what is already there:

```
rm -f web/app/debug.log web/app/cache/acorn/logs/*.log
```

## Check

```
curl -I https://<backend>/app/cache/acorn/logs/laravel.log   # expect 403 or 404
curl -I https://<backend>/app/debug.log                      # expect 403 or 404
```
