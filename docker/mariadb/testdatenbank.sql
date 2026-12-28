-- Eigene Datenbank für die Tests, damit sie niemals Spieldaten löschen.
CREATE DATABASE IF NOT EXISTS aufbauspiel_test;
GRANT ALL PRIVILEGES ON aufbauspiel_test.* TO 'aufbauspiel'@'%';
