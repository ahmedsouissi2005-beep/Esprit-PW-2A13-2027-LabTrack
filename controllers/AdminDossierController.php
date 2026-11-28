<?php
/**
 * controllers/AdminDossierController.php
 * BACKOFFICE du module Dossier médical (rôle admin uniquement) - template Registrar.
 * Comme AdminController, il prépare les données puis appelle render().
 * Toute la logique métier (validation, règles, SQL) reste dans DossierController :
 * l'administrateur applique donc EXACTEMENT les mêmes règles que le patient.
 *
 * CRUD du backoffice :
 *   dossier_medical  : liste (recherche + filtres), consultation, ajout, modification, suppression
 *   entree_medicale  : liste dans le dossier, ajout, modification, suppression
 */
class AdminDossierController extends Controller
{
    protected string $page = 'admin_dossiers';
    protected string $title = 'LabTrack Admin';

    private AuthController $auth;
    private DossierController $dossiers;
    private array $t;

    public function __construct()
    {
        // Le rôle est vérifié côté serveur pour CHAQUE page et action
        AuthController::requireRole('admin');
        $this->auth = new AuthController();
        $this->dossiers = new DossierController();   // partage aussi les textes du module avec les vues
        $this->t = AuthController::loadTranslations();   // contient déjà config/lang/dossier/
    }

    /** Liste des dossiers : chiffres clés, recherche, filtres */
    public function dossiers(): void
    {
        $query = trim((string) ($_GET['q'] ?? ''));
        $groupe = (string) ($_GET['groupe'] ?? '');
        $abnormal = ($_GET['abnormal'] ?? '') === '1';
        // Pagination (20 dossiers par page)
        $all = $this->dossiers->searchDossiers($query, $groupe, $abnormal);
        $pages = max(1, (int) ceil(count($all) / DossierController::ADMIN_PER_PAGE));
        $page = min($pages, max(1, (int) ($_GET['p'] ?? 1)));

        $this->render('dossiers', [
            'title'         => $this->t['dm_admin_title'] . ' · LabTrack Admin',
            'currentPage'   => 'admin_dossiers',
            'admin'         => $this->auth->findById((int) $_SESSION['user_id']),
            'rows'          => array_slice($all, ($page - 1) * DossierController::ADMIN_PER_PAGE, DossierController::ADMIN_PER_PAGE),
            'page'          => $page,
            'pages'         => $pages,
            'resultCount'   => count($all),
            'totalDossiers' => $this->dossiers->countDossiers(),
            'totalEntries'  => $this->dossiers->countEntries(),
            'outOfRange'    => $this->dossiers->countOutOfRange(),
            'query'         => $query,
            'groupe'        => in_array($groupe, DossierController::GROUPES, true) ? $groupe : '',
            'abnormal'      => $abnormal,
            'flash'         => AuthController::pullFlash(),
        ], 'dossier_scripts');
    }

    /** Consultation d'un dossier : Essentiel + toutes ses entrées (filtre par type) */
    public function dossierView(): void
    {
        $dossier = $this->dossiers->findDossierById((int) ($_GET['id'] ?? 0));
        if (!$dossier) {
            AuthController::setFlash('error', 'dm_err_dossier_not_found');
            $this->redirect('admin_dossiers');
        }
        $type = (string) ($_GET['type'] ?? '');
        $type = in_array($type, DossierController::TYPES, true) ? $type : '';
        $this->dossiers->logAdminAccess($dossier->getId(), 'view');   // le patient voit cet accès

        $this->render('dossier_view', [
            'title'       => $this->t['dm_admin_view'] . ' · LabTrack Admin',
            'currentPage' => 'admin_dossiers',
            'admin'       => $this->auth->findById((int) $_SESSION['user_id']),
            'dossier'     => $dossier,
            'patient'     => $dossier->isDependent() ? null : $this->auth->findById($dossier->getUserId()),
            'dependentName' => $dossier->isDependent() ? $this->dossiers->ownerNameOf($dossier) : null,
            'accessLog'   => $this->dossiers->accessLog($dossier->getId(), 10),
            'entries'     => $this->dossiers->entriesOf($dossier->getId(), $type),
            'counts'      => $this->dossiers->countByType($dossier->getId()),
            'typeFilter'  => $type,
            'flash'       => AuthController::pullFlash(),
        ], 'dossier_scripts');
    }

    /** Ajout (sans ?id=) ou modification (avec ?id=) d'un dossier */
    public function dossierForm(): void
    {
        $id = (int) ($_GET['id'] ?? 0);
        $editing = $id > 0;
        $dossier = $editing ? $this->dossiers->findDossierById($id) : null;
        if ($editing && !$dossier) {
            AuthController::setFlash('error', 'dm_err_dossier_not_found');
            $this->redirect('admin_dossiers');
        }

        $available = $editing ? [] : $this->dossiers->patientsWithoutDossier();
        $errors = [];
        $old = $dossier
            ? ['groupe_sanguin' => (string) $dossier->getGroupeSanguin(), 'date_naissance' => (string) $dossier->getDateNaissance(),
               'allergies' => (string) $dossier->getAllergies(), 'maladies_chroniques' => (string) $dossier->getMaladiesChroniques(),
               'contact_urgence_nom' => (string) $dossier->getContactNom(), 'contact_urgence_tel' => (string) $dossier->getContactTel()]
            : DossierController::postToDossierForm([]);
        $selectedUser = 0;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!DossierController::csrfOk($_POST['csrf_token'] ?? null)) {
                $errors[] = $this->t['err_csrf'];
            } else {
                [$errors, $clean] = $this->dossiers->validateDossier($_POST);
                $selectedUser = (int) ($_POST['user_id'] ?? 0);
                // R1 : le patient choisi doit exister et ne pas avoir déjà de dossier
                if (!$editing && !isset($available[$selectedUser])) {
                    $errors[] = $this->t['dm_err_patient'];
                }
                if (empty($errors)) {
                    try {
                        if ($editing) {
                            $this->dossiers->updateDossier($id, $clean);
                            $this->dossiers->logAdminAccess($id, 'edit');
                        } else {
                            $id = $this->dossiers->createDossier($selectedUser, $clean);
                            $this->dossiers->logAdminAccess($id, 'create');
                        }
                        AuthController::setFlash('success', 'dm_msg_dossier_saved');
                        $this->redirect('admin_dossier', 'id=' . $id);
                    } catch (PDOException $ex) {
                        $errors[] = $this->t['err_generic'];
                    }
                }
            }
            $old = DossierController::postToDossierForm($_POST);
        }

        $heading = $editing ? $this->t['dm_admin_edit'] : $this->t['dm_admin_add'];
        $this->render('dossier_form', [
            'title'        => $heading . ' · LabTrack Admin',
            'heading'      => $heading,
            'currentPage'  => 'admin_dossiers',
            'admin'        => $this->auth->findById((int) $_SESSION['user_id']),
            'editing'      => $editing,
            'dossier'      => $dossier,
            'patient'      => $dossier && !$dossier->isDependent() ? $this->auth->findById($dossier->getUserId()) : null,
            'available'    => $available,
            'selectedUser' => $selectedUser,
            'old'          => $old,
            'errors'       => $errors,
            'action'       => 'index.php?page=admin_dossier_form' . ($editing ? '&id=' . $id : ''),
        ], 'dossier_scripts');
    }

    /** POST : supprimer un dossier (et ses entrées) */
    public function dossierDelete(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!DossierController::csrfOk($_POST['csrf_token'] ?? null)) {
                AuthController::setFlash('error', 'err_csrf');
            } elseif ($this->dossiers->findDossierById((int) ($_POST['id'] ?? 0))) {
                $this->dossiers->deleteDossierById((int) $_POST['id']);
                AuthController::setFlash('success', 'dm_msg_dossier_deleted');
            } else {
                AuthController::setFlash('error', 'dm_err_dossier_not_found');
            }
        }
        $this->redirect('admin_dossiers');
    }

    /** Ajout (?dossier_id=) ou modification (?id=) d'une entrée */
    public function entryForm(): void
    {
        $id = (int) ($_GET['id'] ?? 0);
        $editing = $id > 0;
        $entry = $editing ? $this->dossiers->findEntryById($id) : null;
        if ($editing && !$entry) {
            AuthController::setFlash('error', 'dm_err_entry_not_found');
            $this->redirect('admin_dossiers');
        }
        $dossier = $this->dossiers->findDossierById($editing ? $entry->getDossierId() : (int) ($_GET['dossier_id'] ?? 0));
        if (!$dossier) {
            AuthController::setFlash('error', 'dm_err_dossier_not_found');
            $this->redirect('admin_dossiers');
        }

        $analysisMode = $entry !== null && $entry->getType() === 'analyse';   // R11 : correction
        // Pas encore de module de scan : l'admin peut aussi saisir une analyse à la main
        if (!$entry && DossierController::manualAnalysisAllowed()
            && (($_GET['type'] ?? '') === 'analyse' || ($_POST['type'] ?? '') === 'analyse')) {
            $analysisMode = true;
        }
        $type = (string) ($_GET['type'] ?? 'symptome');
        $type = (in_array($type, DossierController::TYPES, true) && ($type !== 'analyse' || $analysisMode)) ? $type : 'symptome';
        $errors = [];
        $old = $entry ? DossierController::entryToForm($entry) : DossierController::emptyEntryForm($type);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!DossierController::csrfOk($_POST['csrf_token'] ?? null)) {
                $errors[] = $this->t['err_csrf'];
            } else {
                [$errors, $clean] = $this->dossiers->validateEntry($_POST, $dossier->getId(), $dossier->getDateNaissance(), $id, $analysisMode);
                if (empty($errors)) {
                    if ($editing) {
                        $this->dossiers->updateEntry($id, $clean);
                    } else {
                        $this->dossiers->insertEntry($dossier->getId(), $clean);
                    }
                    $this->dossiers->logAdminAccess($dossier->getId(), 'entry');
                    AuthController::setFlash('success', $editing ? 'dm_msg_entry_updated' : 'dm_msg_entry_created');
                    $this->redirect('admin_dossier', 'id=' . $dossier->getId());
                }
            }
            $old = DossierController::postToEntryForm($_POST);
        }

        $heading = $editing ? $this->t['dm_entry_edit'] : $this->t['dm_entry_add'];
        $this->render('entry_form', [
            'title'       => $heading . ' · LabTrack Admin',
            'heading'     => $heading,
            'currentPage' => 'admin_dossiers',
            'admin'       => $this->auth->findById((int) $_SESSION['user_id']),
            'editing'     => $editing,
            'analysisMode' => $analysisMode,
            'dossier'     => $dossier,
            'patient'     => $dossier->isDependent() ? null : $this->auth->findById($dossier->getUserId()),
            'old'         => $old,
            'errors'      => $errors,
            'action'      => 'index.php?page=admin_entry_form' . ($editing ? '&id=' . $id : '&dossier_id=' . $dossier->getId()),
            'cancelUrl'   => 'index.php?page=admin_dossier&id=' . $dossier->getId(),
        ], 'dossier_scripts');
    }

    /** POST : supprimer une entrée */
    public function entryDelete(): void
    {
        $dossierId = 0;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!DossierController::csrfOk($_POST['csrf_token'] ?? null)) {
                AuthController::setFlash('error', 'err_csrf');
            } else {
                $entry = $this->dossiers->findEntryById((int) ($_POST['id'] ?? 0));
                if ($entry) {
                    $dossierId = $entry->getDossierId();
                    $this->dossiers->deleteEntryRow($entry->getId());
                    $this->dossiers->logAdminAccess($dossierId, 'entry');
                    AuthController::setFlash('success', 'dm_msg_entry_deleted');
                } else {
                    AuthController::setFlash('error', 'dm_err_entry_not_found');
                }
            }
        }
        if ($dossierId > 0) {
            $this->redirect('admin_dossier', 'id=' . $dossierId);
        }
        $this->redirect('admin_dossiers');
    }
}
