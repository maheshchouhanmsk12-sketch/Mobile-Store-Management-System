#!/bin/bash
set -e

PORT="${PORT:-10000}"

# Bind Apache dynamically to Render's $PORT
sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Reverse proxy fixes: prevent Apache from appending internal :10000 port on redirects
cat > /etc/apache2/conf-available/render-proxy.conf << 'EOF'
ServerName localhost
UseCanonicalName Off
UseCanonicalPhysicalPort Off

<Directory /var/www/html>
    Options Indexes FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>
EOF

a2enconf render-proxy >/dev/null 2>&1 || true

# Clean up stale PID file if present and start Apache in foreground
rm -f /var/run/apache2/apache2.pid
exec apache2-foreground
