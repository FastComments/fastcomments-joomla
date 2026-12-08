# FastComments Joomla tests

## Unit tests

```
composer install
vendor/bin/phpunit
```

They cover the library classes that do not need Joomla: `Settings`, `ArticleThread`, `SsoPayload`, `WebhookSignature`, `CommentNotification` and `Styles`.

## Integration tests

```
npm run build
node test/run-integration.mjs
```

The runner:

1. starts a fresh stack from `test/docker-compose.yml`: Joomla, MariaDB, Mailpit and a mock FastComments API (`test/mock-api/server.mjs`), which records every request
2. waits for Joomla's unattended install
3. installs `dist/pkg_fastcomments.zip` with `cli/joomla.php extension:install`
4. points Joomla's mail at Mailpit and runs `test/fixtures/seed.php`, which sets the plugin config and creates two categories, five articles and two modules
5. runs `test/integration/*.test.mjs` one file at a time

| Option | Effect |
|---|---|
| `JOOMLA_IMAGE=joomla:6.2-php8.4-apache` | Joomla version to test. Default `joomla:5.4-php8.3-apache`. `fastcomments-joomla-test:4.4-php7.4` is Joomla 4.4 on PHP 7.4, which Docker Hub does not have: the runner builds it from `test/images/joomla-4.4-php7.4`. |
| `--reuse` | Keep the running stack; only reinstall the package and reseed. |
| `--down` | Remove the stack afterwards. |
| `JOOMLA_PORT`, `MAILPIT_PORT`, `MOCK_API_PORT` | Host ports. Defaults 8087, 8097 and 9087. |

With the stack up:

- Site: <http://localhost:8087>
- Admin: <http://localhost:8087/administrator>, user `admin`, password `AdminPass123456`
- Mail: <http://localhost:8097>
- Mock API requests: <http://localhost:9087/__requests>

The plugin's Site URL points at the mock API, so the noscript iframe and page sync go there; the widget scripts still load from the real CDN with the `demo` tenant.

`test/fixtures/plugin-params.php '<json>'` changes plugin settings in a running stack:

```
docker compose -f test/docker-compose.yml exec -u www-data joomla php /opt/fixtures/plugin-params.php '{"comment_style": "livechat"}'
```

Remove the stack with `docker compose -f test/docker-compose.yml down -v`.

## Notes

- `JOOMLA_ADMIN_PASSWORD` must be longer than 12 characters, or the image skips its unattended install without an error.
- `/opt/extensions` is mounted read-only and the installer unpacks next to the ZIP, so the runner copies the ZIP to `/var/www/html/tmp` first.
- The build clears the contents of `dist/` rather than the directory, so the bind mount survives rebuilds.
