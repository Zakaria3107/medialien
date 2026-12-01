-- Contrôles de cohérence des données de démo.
-- Usage : docker compose exec -T database mysql -umedialien -pmedialien_dev medialien < docker/mysql/check-fixtures.sql

SELECT '1. Volumes' AS controle;
SELECT (SELECT COUNT(*) FROM site) sites, (SELECT COUNT(*) FROM plan) formules, (SELECT COUNT(*) FROM work) oeuvres,
       (SELECT COUNT(*) FROM edition) editions, (SELECT COUNT(*) FROM copy) exemplaires,
       (SELECT COUNT(*) FROM `member`) adherents, (SELECT COUNT(*) FROM app_user) comptes;
SELECT (SELECT COUNT(*) FROM loan WHERE returned_at IS NULL) prets_en_cours,
       (SELECT COUNT(*) FROM loan WHERE returned_at IS NULL AND due_at < NOW()) dont_en_retard,
       (SELECT COUNT(*) FROM loan WHERE returned_at IS NOT NULL) prets_passes,
       (SELECT COUNT(*) FROM reservation WHERE status = 'waiting') resa_en_file,
       (SELECT COUNT(*) FROM reservation WHERE status = 'ready') resa_pretes,
       (SELECT COUNT(*) FROM transfer WHERE status = 'in_transit') transferts_en_cours,
       (SELECT COUNT(*) FROM fine) penalites;
SELECT status, COUNT(*) n FROM copy GROUP BY status;
SELECT w.type, COUNT(*) oeuvres_jamais_empruntees FROM work w
 WHERE NOT EXISTS (SELECT 1 FROM loan l JOIN copy c ON c.id = l.copy_id JOIN edition e ON e.id = c.edition_id WHERE e.work_id = w.id)
 GROUP BY w.type;

SELECT '2. Invariants (chaque ligne doit valoir 0)' AS controle;
SELECT 'exemplaire avec 2 prets en cours' regle, COUNT(*) n FROM (SELECT copy_id FROM loan WHERE returned_at IS NULL GROUP BY copy_id HAVING COUNT(*) > 1) x
UNION ALL SELECT 'prets qui se chevauchent sur un exemplaire', COUNT(*) FROM loan a JOIN loan b ON a.copy_id = b.copy_id AND a.id < b.id
  AND a.loaned_at < COALESCE(b.returned_at, NOW()) AND b.loaned_at < COALESCE(a.returned_at, NOW())
UNION ALL SELECT 'exemplaire on_loan sans pret en cours', COUNT(*) FROM copy c WHERE c.status = 'on_loan' AND NOT EXISTS (SELECT 1 FROM loan l WHERE l.copy_id = c.id AND l.returned_at IS NULL)
UNION ALL SELECT 'pret en cours sur exemplaire non on_loan', COUNT(*) FROM loan l JOIN copy c ON c.id = l.copy_id WHERE l.returned_at IS NULL AND c.status <> 'on_loan'
UNION ALL SELECT 'adherent au-dela du quota de prets', COUNT(*) FROM (SELECT m.id FROM `member` m JOIN plan p ON p.id = m.plan_id JOIN loan l ON l.member_id = m.id AND l.returned_at IS NULL GROUP BY m.id, p.max_loans HAVING COUNT(*) > p.max_loans) x
UNION ALL SELECT 'adherent au-dela du quota de reservations', COUNT(*) FROM (SELECT m.id FROM `member` m JOIN plan p ON p.id = m.plan_id JOIN reservation r ON r.member_id = m.id AND r.status IN ('waiting','ready') GROUP BY m.id, p.max_reservations HAVING COUNT(*) > p.max_reservations) x
UNION ALL SELECT 'deux reservations actives meme adherent/oeuvre', COUNT(*) FROM (SELECT member_id, work_id FROM reservation WHERE status IN ('waiting','ready') GROUP BY member_id, work_id HAVING COUNT(*) > 1) x
UNION ALL SELECT 'file en attente alors qu un exemplaire est disponible', COUNT(*) FROM reservation r WHERE r.status = 'waiting' AND r.assigned_copy_id IS NULL
  AND EXISTS (SELECT 1 FROM copy c JOIN edition e ON e.id = c.edition_id WHERE e.work_id = r.work_id AND c.status = 'available')
UNION ALL SELECT 'reservation prete sans exemplaire on_hold', COUNT(*) FROM reservation r LEFT JOIN copy c ON c.id = r.assigned_copy_id WHERE r.status = 'ready' AND (c.id IS NULL OR c.status <> 'on_hold')
UNION ALL SELECT 'exemplaire in_transit sans transfert en cours', COUNT(*) FROM copy c WHERE c.status = 'in_transit' AND NOT EXISTS (SELECT 1 FROM transfer t WHERE t.copy_id = c.id AND t.status = 'in_transit')
UNION ALL SELECT 'penalite de retard > 30 MAD', COUNT(*) FROM fine WHERE type = 'late' AND amount_cents > 3000
UNION ALL SELECT 'penalite <= 0', COUNT(*) FROM fine WHERE amount_cents <= 0
UNION ALL SELECT 'date dans le futur (pret, reservation, transfert, penalite)',
  (SELECT COUNT(*) FROM loan WHERE loaned_at > NOW() OR returned_at > NOW())
  + (SELECT COUNT(*) FROM reservation WHERE created_at > NOW() OR ready_at > NOW())
  + (SELECT COUNT(*) FROM transfer WHERE sent_at > NOW() OR received_at > NOW())
  + (SELECT COUNT(*) FROM fine WHERE created_at > NOW())
UNION ALL SELECT 'pret apres la perte/degradation', COUNT(*) FROM copy c JOIN loan l ON l.copy_id = c.id WHERE c.status IN ('lost','damaged')
  AND l.loaned_at > (SELECT MAX(f.created_at) FROM fine f JOIN loan l2 ON l2.id = f.loan_id WHERE l2.copy_id = c.id AND f.type IN ('lost','damaged'));

SELECT '3. Comptes de demo' AS controle;
SELECT u.email, m.card_number, p.name formule, s.name site,
       (SELECT COUNT(*) FROM loan l WHERE l.member_id = m.id AND l.returned_at IS NULL) prets_en_cours,
       (SELECT COUNT(*) FROM loan l WHERE l.member_id = m.id AND l.returned_at IS NULL AND l.due_at < NOW()) en_retard,
       (SELECT COUNT(*) FROM loan l WHERE l.member_id = m.id AND l.returned_at IS NOT NULL) historique,
       (SELECT COUNT(*) FROM reservation r WHERE r.member_id = m.id AND r.status IN ('waiting','ready')) reservations,
       (SELECT COALESCE(SUM(amount_cents), 0) / 100 FROM fine f WHERE f.member_id = m.id AND f.status = 'unpaid') impaye_mad
FROM `member` m JOIN app_user u ON u.id = m.user_id JOIN plan p ON p.id = m.plan_id JOIN site s ON s.id = m.home_site_id
WHERE u.email LIKE '%@medialien.test';
SELECT email, roles FROM app_user WHERE email LIKE '%@medialien.test';
