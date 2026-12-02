# Deploying the Clinic system

The Clinic system has two parts:

| Part | Repository | Runs as |
|---|---|---|
| Backend (Laravel API) | `clinic` | PHP under Apache, web root = `clinic/public` |
| Frontend (Vue) | `clinic-frontend` | Static files built into `dist/`, served by Apache |

It is meant for the office network only. Only the staff listed in `config/clinic.php`
(`allowed_user_ids`) can log in, using their HRIS account.

Do the steps in order. Each step ends with a check.

---

## 1. Database account

Do not use `dbadmin` or `root`. Create a dedicated account that can only use `clinic_db`
and read five HRIS tables.

1. Open [database/sql/create_clinic_db_user.sql](database/sql/create_clinic_db_user.sql).
2. Replace `<app-server-ip>`, `<strong-password>` and `<live-hris-database>`.
3. Run it as a MySQL administrator on the database server.

**Check:** `SHOW GRANTS FOR 'clinic_app'@'<app-server-ip>';` lists only those grants.

> The development `.env` points to the **test** HRIS database (`primehris_db_test`).
> On the server, use the live HRIS database.

---

## 2. Backend

```bash
git clone <clinic repository> clinic
cd clinic
composer install --no-dev --optimize-autoloader
copy .env.production.example .env      # then fill in every <...> value
php artisan key:generate
php artisan migrate --force
php artisan config:cache
php artisan route:cache
```

`FRONTEND_URL` must be the exact address people type to open the frontend
(for example `https://clinic.doh12.local`). If it is wrong, the browser blocks every request.

### Apache

Point the site's document root at **`clinic/public`**, never at `clinic/`.
Otherwise `.env` (with the database password) can be downloaded.

```apache
<VirtualHost *:443>
    ServerName clinic-api.doh12.local
    DocumentRoot "C:/laragon/www/clinic/public"
    <Directory "C:/laragon/www/clinic/public">
        AllowOverride All
        Require all granted
    </Directory>
    # SSL lines: see step 5
</VirtualHost>
```

The `storage/` and `bootstrap/cache/` folders must be writable by Apache.

**Check:**
- `https://clinic-api.doh12.local/api/employees` returns `401 {"message":"Unauthenticated."}`
- `https://clinic-api.doh12.local/.env` returns 404, not the file

---

## 3. Frontend

```bash
git clone <clinic-frontend repository> clinic-frontend
cd clinic-frontend
copy .env.example .env.production.local   # set VITE_API_URL to the backend address + /api
npm ci
npm run build
```

`VITE_API_URL` is built into the files, so run `npm run build` again whenever it changes.

Serve the `dist/` folder with Apache (`AllowOverride All`, with `mod_rewrite` and
`mod_headers` enabled). The `.htaccess` inside `dist/` handles page reloads and adds the
security headers.

**Check:** open the frontend, log in, reload the PhilPEN page (no 404), log out.

---

## 4. PHP settings (php.ini on the server)

```ini
expose_php = Off          ; do not reveal the PHP version
display_errors = Off      ; errors go to the log, not the browser
log_errors = On
opcache.enable = 1        ; much faster responses
```

Restart Apache after changing `php.ini`.

**Check:** the response headers no longer contain `X-Powered-By`.

---

## 5. HTTPS

Login passwords and medical data cross the network, so use HTTPS even inside the office.

- Use a certificate from the office's internal CA if there is one, or
- create one with Laragon (*Menu → Apache → SSL*) or `mkcert`, and install its root
  certificate on the clinic staff's computers.

Then use `https://` in `FRONTEND_URL`, `APP_URL` and `VITE_API_URL`, rebuild the frontend
and run `php artisan config:cache` again.

**Check:** the browser shows the padlock with no warning on both addresses.

---

## Final checklist

- [ ] `APP_ENV=production` and `APP_DEBUG=false`
- [ ] Database uses `clinic_app`, not an admin account
- [ ] HRIS settings point to the live HRIS database
- [ ] Backend document root is `clinic/public`
- [ ] `FRONTEND_URL` and `VITE_API_URL` match the real addresses
- [ ] `expose_php = Off`, `display_errors = Off`
- [ ] HTTPS on both addresses
- [ ] Logged in as one allowed user and confirmed another HRIS user is refused

---

## Later changes

| To | Do |
|---|---|
| Add or remove a clinic user | Edit `allowed_user_ids` in `config/clinic.php`, then `php artisan config:cache`. A removed user is blocked right away, even if logged in. |
| Change the token lifetime | Edit `SANCTUM_EXPIRATION` in `.env`, then `php artisan config:cache` |
| Update the backend | `git pull`, `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, `php artisan config:cache`, `php artisan route:cache` |
| Update the frontend | `git pull`, `npm ci`, `npm run build` |
