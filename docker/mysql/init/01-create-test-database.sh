# Exécuté une seule fois, au premier démarrage du volume MySQL (fichier « sourcé »
# par l'entrypoint officiel, d'où l'accès à docker_process_sql).
# Crée la base de test utilisée par PHPUnit : Doctrine ajoute le suffixe « _test »
# au nom de la base en environnement de test (config/packages/doctrine.yaml).
docker_process_sql --database=mysql <<SQL
CREATE DATABASE IF NOT EXISTS \`${MYSQL_DATABASE}_test\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON \`${MYSQL_DATABASE}_test\`.* TO '${MYSQL_USER}'@'%';
FLUSH PRIVILEGES;
SQL
