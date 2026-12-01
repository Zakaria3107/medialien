-- Exécuté une seule fois à la création du volume MySQL.
-- L'utilisateur applicatif peut aussi créer/gérer la base de test (maktaba_test).
GRANT ALL PRIVILEGES ON `maktaba%`.* TO 'maktaba'@'%';
FLUSH PRIVILEGES;
