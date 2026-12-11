#!/bin/bash
set -e

SITE_NAME="slotewise.shanjum.com"
SOURCE_DIR="/opt/lampp/htdocs/slotwise/backend"

if [ -d "/www/wwwroot/${SITE_NAME}/backend" ]; then
    TARGET_DIR="/www/wwwroot/${SITE_NAME}/backend"
else
    TARGET_DIR="/www/wwwroot/${SITE_NAME}"
fi

VHOST_CONF="/www/server/panel/vhost/nginx/${SITE_NAME}.conf"
REWRITE_CONF="/www/server/panel/vhost/rewrite/${SITE_NAME}.conf"

if [ "$(id -u)" -ne 0 ]; then
    echo "This script must be run as root (with sudo)."
    exit 1
fi

echo "==> Deploying SlotWise project to aaPanel (${SITE_NAME})..."

# 1. Ensure target directory exists
mkdir -p "${TARGET_DIR}"

# 2. Sync project files from backend (preserve production .env and sqlite database)
echo "==> Syncing files from ${SOURCE_DIR} to ${TARGET_DIR}..."
rsync -av \
    --exclude='.git' \
    --exclude='.env' \
    --exclude='database/database.sqlite' \
    "${SOURCE_DIR}/" "${TARGET_DIR}/"

# 3. Configure .env
echo "==> Updating .env for production domain..."
if [ -f "${TARGET_DIR}/.env" ]; then
    sed -i "s|^APP_URL=.*|APP_URL=https://${SITE_NAME}|g" "${TARGET_DIR}/.env"
    sed -i "s|^APP_ENV=.*|APP_ENV=production|g" "${TARGET_DIR}/.env"
fi

# 4. Set directory permissions for www user
echo "==> Setting directory permissions..."
rm -f "${TARGET_DIR}/index.html" "${TARGET_DIR}/404.html" "${TARGET_DIR}/502.html"
chown -R www:www "${TARGET_DIR}"
chmod -R 755 "${TARGET_DIR}"
chmod -R 775 "${TARGET_DIR}/storage" "${TARGET_DIR}/bootstrap/cache" "${TARGET_DIR}/database"
if [ -f "${TARGET_DIR}/database/database.sqlite" ]; then
    chmod 664 "${TARGET_DIR}/database/database.sqlite"
fi

# Clear any cached bootstrap config/routes
if [ -f "${TARGET_DIR}/artisan" ]; then
    su -s /bin/bash www -c "cd ${TARGET_DIR} && /www/server/php/84/bin/php artisan config:clear && /www/server/php/84/bin/php artisan view:clear && /www/server/php/84/bin/php artisan route:clear" || true
fi

# 5. Configure Nginx root to point to /public
if [ -f "${VHOST_CONF}" ]; then
    echo "==> Updating Nginx root directory in ${VHOST_CONF}..."
    sed -i "s|root /www/wwwroot/${SITE_NAME}.*;|root ${TARGET_DIR}/public;|g" "${VHOST_CONF}"
else
    echo "Note: Vhost conf ${VHOST_CONF} not found yet. You can set Run Directory to /public in aaPanel GUI."
fi

# 6. Configure Laravel rewrite rules
if [ -d "/www/server/panel/vhost/rewrite" ]; then
    echo "==> Setting Laravel URL rewrite rules..."
    cat << 'EOF' > "${REWRITE_CONF}"
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
EOF
    chown www:www "${REWRITE_CONF}" 2>/dev/null || true
fi

# 7. Reload Nginx
echo "==> Reloading Nginx..."
if [ -f /www/server/nginx/sbin/nginx ]; then
    /www/server/nginx/sbin/nginx -t && /www/server/nginx/sbin/nginx -s reload || true
elif command -v nginx > /dev/null 2>&1; then
    nginx -t && nginx -s reload || true
fi

echo ""
echo "=========================================================="
echo " Deployment Complete!"
echo " Domain: https://${SITE_NAME}"
echo " Web root: ${TARGET_DIR}/public"
echo "=========================================================="
