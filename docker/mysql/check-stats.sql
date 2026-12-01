-- Recalcul indépendant (SQL brut) des 3 statistiques de /statistiques, période = 365 derniers jours.
-- Usage : docker compose exec -T database mysql -umedialien -pmedialien_dev medialien < docker/mysql/check-stats.sql

SELECT 'Rotation par type et site (prets / exemplaires en stock)' AS controle;
SELECT t.type, s.name AS site,
       (SELECT COUNT(*) FROM loan l JOIN copy c ON c.id = l.copy_id JOIN edition e ON e.id = c.edition_id JOIN work w ON w.id = e.work_id
         WHERE w.type = t.type AND l.loan_site_id = s.id AND l.loaned_at >= NOW() - INTERVAL 365 DAY) AS prets,
       (SELECT COUNT(*) FROM copy c JOIN edition e ON e.id = c.edition_id JOIN work w ON w.id = e.work_id
         WHERE w.type = t.type AND c.home_site_id = s.id AND c.status NOT IN ('lost', 'damaged', 'withdrawn')) AS exemplaires
FROM (SELECT 'book' AS type UNION SELECT 'comic' UNION SELECT 'dvd') t CROSS JOIN site s
ORDER BY t.type, s.name;

SELECT 'Top 10 des plus empruntes (365 jours)' AS controle;
SELECT w.title, COUNT(*) AS prets FROM loan l JOIN copy c ON c.id = l.copy_id JOIN edition e ON e.id = c.edition_id JOIN work w ON w.id = e.work_id
WHERE l.loaned_at >= NOW() - INTERVAL 365 DAY GROUP BY w.id, w.title ORDER BY prets DESC, w.title LIMIT 10;

SELECT 'Jamais empruntes' AS controle;
SELECT COUNT(*) AS oeuvres_jamais_empruntees FROM work w
WHERE NOT EXISTS (SELECT 1 FROM loan l JOIN copy c ON c.id = l.copy_id JOIN edition e ON e.id = c.edition_id WHERE e.work_id = w.id);
