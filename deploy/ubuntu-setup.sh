#!/usr/bin/env bash
set -euo pipefail

# Ubuntu 22.04/24.04 setup script for DNU Campus Waste Classification & Routing
PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

echo "[1/5] Installing Apache, PHP, MySQL, Python3..."
sudo apt-get update
sudo apt-get install -y apache2 php php-mysql php-curl php-mbstring php-fileinfo \
    mysql-server python3 python3-venv python3-pip git

echo "[2/5] Setting up Python virtual environment for AI service..."
python3 -m venv "${PROJECT_DIR}/ai/.venv"
"${PROJECT_DIR}/ai/.venv/bin/pip" install --upgrade pip
"${PROJECT_DIR}/ai/.venv/bin/pip" install -r "${PROJECT_DIR}/ai/requirements.txt"

echo "[3/5] Initializing MySQL database..."
sudo mysql -e "CREATE DATABASE IF NOT EXISTS campus_waste_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
sudo mysql -e "CREATE USER IF NOT EXISTS 'waste_user'@'localhost' IDENTIFIED BY 'waste_password';"
sudo mysql -e "GRANT ALL PRIVILEGES ON campus_waste_db.* TO 'waste_user'@'localhost'; FLUSH PRIVILEGES;"
sudo mysql campus_waste_db < "${PROJECT_DIR}/database/migrations/001_init_schema.sql"
sudo mysql campus_waste_db < "${PROJECT_DIR}/database/seed/001_campus_4_classes.sql"

echo "[4/5] Configuring Apache VirtualHost..."
mkdir -p "${PROJECT_DIR}/web/uploads"
sudo chown -R www-data:www-data "${PROJECT_DIR}/web/uploads"
sudo chmod 755 "${PROJECT_DIR}/web/uploads"
sudo a2enmod rewrite headers

echo "[5/5] Next steps:"
echo "  - Point Apache DocumentRoot to ${PROJECT_DIR}/web"
echo "  - Install systemd service: sudo cp ${PROJECT_DIR}/deploy/waste-ai.service /etc/systemd/system/"
echo "  - Update WorkingDirectory/User in waste-ai.service, then: sudo systemctl enable --now waste-ai"
