#!/bin/sh
# Corrige permisos de escritura en moodledata y mod_neurolearn, actualiza BD y purga cachés
# ejecutando siempre los CLI de Moodle como usuario 'daemon' (nunca como 'root').
#
# Uso desde el host:
#   docker compose exec -u root moodle_app sh /opt/neurolearn-scripts/fix_moodle_permissions.sh

set -e

echo "[NeuroLearn] Corrigiendo propietario y permisos en /bitnami/moodledata y plugin..."
chown -R daemon:root /bitnami/moodledata
chmod -R u+rwX,g+rwX /bitnami/moodledata

if [ -d /bitnami/moodle/public/mod/neurolearn ]; then
    chown -R daemon:root /bitnami/moodle/public/mod/neurolearn
    find /bitnami/moodle/public/mod/neurolearn -type d -exec chmod 755 {} +
    find /bitnami/moodle/public/mod/neurolearn -type f -exec chmod 644 {} +
fi

echo "[NeuroLearn] Ejecutando upgrade.php como daemon..."
su -s /bin/sh daemon -c "php /bitnami/moodle/public/admin/cli/upgrade.php --non-interactive || php /bitnami/moodle/admin/cli/upgrade.php --non-interactive"

echo "[NeuroLearn] Purgando cachés de Moodle como daemon..."
su -s /bin/sh daemon -c "php /bitnami/moodle/public/admin/cli/purge_caches.php || php /bitnami/moodle/admin/cli/purge_caches.php"

echo "[NeuroLearn] Permisos, migración y cachés listos."
