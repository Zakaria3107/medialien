-- Exécuté une seule fois à la création du volume MySQL.
-- L'utilisateur applicatif peut aussi créer/gérer la base de test (medialien_test).
GRANT ALL PRIVILEGES ON `medialien%`.* TO 'medialien'@'%';
FLUSH PRIVILEGES;
