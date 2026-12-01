-- File d'attente et exemplaires d'une œuvre (ici : Maus), dans l'ordre réel de service.
-- Usage : docker compose exec -T database mysql -umedialien -pmedialien_dev medialien --table < docker/mysql/queue-of-work.sql

SET @work = (SELECT id FROM work WHERE title LIKE 'Maus%' LIMIT 1);

SELECT 'File (ordre de service : created_at, puis id)' AS info;
SELECT r.id, r.status, m.card_number AS carte, CONCAT(u.first_name, ' ', u.last_name) AS adherent,
       s.name AS site_retrait, r.created_at, r.assigned_copy_id, r.ready_at, r.hold_until
FROM reservation r
JOIN `member` m ON m.id = r.member_id
JOIN app_user u ON u.id = m.user_id
JOIN site s ON s.id = r.pickup_site_id
WHERE r.work_id = @work AND r.status IN ('waiting', 'ready')
ORDER BY r.created_at, r.id;

SELECT 'Exemplaires' AS info;
SELECT c.barcode, c.status, hs.name AS site_origine, cs.name AS site_actuel
FROM copy c JOIN edition e ON e.id = c.edition_id
JOIN site hs ON hs.id = c.home_site_id JOIN site cs ON cs.id = c.current_site_id
WHERE e.work_id = @work;

SELECT 'Derniers prets de ML10000348' AS info;
SELECT l.id, m.card_number, l.loaned_at, l.returned_at, rs.name AS site_retour
FROM loan l JOIN copy c ON c.id = l.copy_id JOIN `member` m ON m.id = l.member_id
LEFT JOIN site rs ON rs.id = l.return_site_id
WHERE c.barcode = 'ML10000348' ORDER BY l.loaned_at DESC LIMIT 3;
