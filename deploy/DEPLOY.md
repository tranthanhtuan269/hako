# Production deploy (Ubuntu + Nginx + MySQL)

## Requirements

- PHP 8.1+ with FPM, Nginx, MySQL 8, Composer

## App path

```bash
sudo mkdir -p /var/www/thuoc360
sudo rsync -a --exclude='.git' --exclude='node_modules' --exclude='public/storage' --exclude='.env' ./ /var/www/thuoc360/
cd /var/www/thuoc360
composer install --no-dev --optimize-autoloader
cp .env.example .env && php artisan key:generate
```

Set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://thuoc360.com`, MySQL credentials, and `SITE_*` vars (see `.env.example`).

## Database

```bash
php artisan migrate --seed --force
```

## Nginx & SSL

```bash
sudo cp deploy/nginx.conf /etc/nginx/sites-available/thuoc360
sudo ln -sf /etc/nginx/sites-available/thuoc360 /etc/nginx/sites-enabled/thuoc360
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d thuoc360.com -d www.thuoc360.com
```

## Permissions & cache

Nginx and PHP-FPM run as `www-data`. If `php artisan` is run as root, files under `storage/framework/cache` and compiled views are created as `root:root`. The site can still read them, but it cannot replace them. Logo, favicon, and other branding then stay on the old cached value after a successful admin save.

Always run Artisan as the web user, and fix ownership after every deploy:

```bash
sudo chown -R www-data:www-data /var/www/thuoc360
sudo chmod -R 775 storage bootstrap/cache
sudo bash deploy/post-deploy.sh /var/www/thuoc360
```

Or manually:

```bash
rm -f /var/www/thuoc360/public/storage
ln -sfn /var/www/thuoc360/storage/app/public /var/www/thuoc360/public/storage
sudo chown -R www-data:www-data storage bootstrap/cache
sudo -u www-data env HOME=/tmp XDG_CONFIG_HOME=/tmp php artisan cache:clear
sudo -u www-data env HOME=/tmp XDG_CONFIG_HOME=/tmp php artisan view:clear
sudo -u www-data env HOME=/tmp XDG_CONFIG_HOME=/tmp php artisan storage:link
```

Do not run `php artisan` as root. `www-data` cannot write `/var/www/.config`, so set `HOME=/tmp` and `XDG_CONFIG_HOME=/tmp`.

`SiteSetting::set()` writes the new value with `Cache::put` (not only `Cache::forget`) so a saved logo replaces the forever cache immediately.

## Logo looks unsaved

Admin → Logo & Social can store the file and the `site_logo` row while the header still shows the placeholder. Two causes:

1. **Embedded SVG inside a PNG.** Some exports include an `image/svg+xml` chunk, so the bytes `<svg` appear in the middle of a real PNG. `PublicImage::detectFormat()` must check PNG/JPEG/GIF/WebP signatures first, and only treat a file as SVG when the document itself starts with `<svg` or an XML/SVG prologue (`looksLikeSvgDocument()`). Do not search the whole binary for `<svg`.
2. **Cache owned by root.** See Permissions & cache above. Symptom: the database has `site_logo`, the file is in `storage/app/public/site/branding/`, and `SiteBranding::logoUrl()` is still null or stale until `storage/framework/cache` is owned by `www-data` and the cache is cleared as that user.

After a code change, reload PHP-FPM (`systemctl reload php8.5-fpm`) so OPcache (`revalidate_freq=60`) picks it up immediately.

Admin: `https://thuoc360.com/login` — `admin@thuoc360.com` / `password` (change after deploy).
