<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Edition;
use App\Entity\User;
use App\Enum\ImportStatus;
use App\Exception\BusinessRuleException;
use App\OpenLibrary\OpenLibraryUnavailableException;
use App\Repository\EditionRepository;
use App\Service\CatalogImportService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Créer des fiches à partir d'ISBN (Open Library) : à l'unité avec aperçu, ou par lot. */
#[Route('/guichet/import')]
#[IsGranted(User::ROLE_LIBRARIAN)]
final class CatalogImportController extends AbstractController
{
    /** Au-delà, on demande la commande console (évite une page qui attend trop longtemps). */
    private const MAX_BATCH = 200;

    public function __construct(private readonly CatalogImportService $importer)
    {
    }

    #[Route('', name: 'import_home', methods: ['GET'])]
    public function home(EditionRepository $editions): Response
    {
        return $this->render('import/home.html.twig', [
            'incompleteCount' => $editions->count(['incomplete' => true]),
        ]);
    }

    /** Aperçu à l'unité : rien n'est enregistré tant que le bibliothécaire n'a pas validé. */
    #[Route('/apercu', name: 'import_preview', methods: ['GET'])]
    public function preview(Request $request): Response
    {
        $input = $request->query->getString('isbn');
        try {
            $result = $this->importer->preview($input);
        } catch (OpenLibraryUnavailableException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('import_home');
        }

        return $this->render('import/preview.html.twig', [
            'result' => $result,
            'applicable' => CatalogImportService::APPLICABLE_FIELDS,
        ]);
    }

    #[Route('/creer', name: 'import_create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $this->assertCsrf($request);
        $input = $request->request->getString('isbn');
        try {
            $choice = $request->request->getString('work_choice');
            $result = $this->importer->import($input, '' === $choice ? null : $choice);
            $edition = $result->edition;
            $this->addFlash(ImportStatus::Incomplete === $result->status ? 'warning' : 'success', sprintf(
                'Fiche créée : « %s » (ISBN %s). %s Ajoutez les exemplaires dans le back-office.',
                $edition?->getWork()->getTitle(), $result->isbn,
                ImportStatus::Incomplete === $result->status ? $result->message() : ''));

            return $this->redirectToRoute('catalog_work', ['id' => $edition?->getWork()->getId()]);
        } catch (BusinessRuleException|OpenLibraryUnavailableException $e) {
            $this->addFlash('error', $e->getMessage());

            return $this->redirectToRoute('import_preview', ['isbn' => $input]);
        }
    }

    /** Écran de comparaison : le bibliothécaire coche les champs à reprendre d'Open Library. */
    #[Route('/editions/{id}/appliquer', name: 'import_apply', methods: ['POST'])]
    public function apply(Edition $edition, Request $request): Response
    {
        $this->assertCsrf($request);
        $fields = array_values(array_filter((array) $request->request->all('fields'), 'is_string'));
        if ([] === $fields) {
            $this->addFlash('warning', 'Aucun champ coché : la fiche reste inchangée.');
        } else {
            try {
                $this->importer->applyRemoteValues($edition, $fields);
                $this->addFlash('success', sprintf('%d champ(s) repris d\'Open Library ; les autres sont conservés.', \count($fields)));
            } catch (BusinessRuleException|OpenLibraryUnavailableException $e) {
                $this->addFlash('error', $e->getMessage());
            }
        }

        return $this->redirectToRoute('import_preview', ['isbn' => $edition->getIsbn()]);
    }

    #[Route('/lot', name: 'import_batch', methods: ['POST'])]
    public function batch(Request $request): Response
    {
        $this->assertCsrf($request);
        $text = $request->request->getString('isbns');
        $file = $request->files->get('csv');
        if ($file instanceof UploadedFile && $file->isValid()) {
            $text .= "\n".$file->getContent();
        }
        $inputs = CatalogImportService::parseList($text);

        if ([] === $inputs) {
            $this->addFlash('warning', 'Aucun ISBN trouvé : un ISBN par ligne, ou un CSV avec les ISBN en 1re colonne.');

            return $this->redirectToRoute('import_home');
        }
        if (\count($inputs) > self::MAX_BATCH) {
            $this->addFlash('warning', sprintf('%d lignes : au-delà de %d, utilisez la commande « bin/console app:catalog:import-isbn fichier.csv ».', \count($inputs), self::MAX_BATCH));

            return $this->redirectToRoute('import_home');
        }

        try {
            $results = $this->importer->importBatch($inputs);
        } catch (OpenLibraryUnavailableException $e) {
            $this->addFlash('error', $e->getMessage().' Aucune fiche n\'a été créée.');

            return $this->redirectToRoute('import_home');
        }

        $summary = [];
        foreach ($results as $result) {
            $summary[$result->status->value] = ($summary[$result->status->value] ?? 0) + 1;
        }

        return $this->render('import/batch.html.twig', ['results' => $results, 'summary' => $summary, 'statuses' => ImportStatus::cases()]);
    }

    /** « Fiches à compléter » : éditions importées avec des champs manquants (DECISIONS Q5). */
    #[Route('/a-completer', name: 'import_incomplete', methods: ['GET'])]
    public function incomplete(EditionRepository $editions): Response
    {
        return $this->render('import/incomplete.html.twig', [
            'editions' => $editions->findBy(['incomplete' => true], ['importedAt' => 'DESC']),
        ]);
    }

    private function assertCsrf(Request $request): void
    {
        if (!$this->isCsrfTokenValid('import', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }
}
