<?php
declare(strict_types=1);

use App\Entity\User;
use App\Kernel;
use App\Service\{CategorieInterventionManager, DisponibiliteManager, PlanningConflictService, PriorityLevels, SpecialiteManager, TechnicienDirectory};
use Doctrine\DBAL\Connection;
use Psr\Log\NullLogger;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

if (PHP_SAPI !== 'cli') {
    exit;
}

require dirname(__DIR__).'/vendor/autoload.php';
(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

function verify(bool $condition, string $case): void
{
    if (!$condition) {
        throw new RuntimeException($case);
    }
    echo "OK $case\n";
}

function slot(string $value): DateTimeImmutable
{
    return new DateTimeImmutable($value, new DateTimeZone('Africa/Tunis'));
}

function requestAs(Kernel $kernel, ?User $user, string $path, string $method = 'GET', array $data = []): Response
{
    $request = Request::create($path, $method, $data);
    $session = new Session(new MockArraySessionStorage());
    if ($user !== null) {
        $session->set('_security_main', serialize(new UsernamePasswordToken($user, 'main', $user->getRoles())));
        $request->cookies->set($session->getName(), $session->getId());
    }
    $request->setSession($session);
    return $kernel->handle($request);
}

function addIntervention(Connection $db, int $clientId, int $categoryId, int $technicianId, string $status, ?string $start, ?string $end, ?string $realStart = null, ?string $realEnd = null): int
{
    $db->insert('intervention', [
        'titre' => 'Vérification planning',
        'description' => 'Fixture de test isolée',
        'adresse_intervention' => 'Test',
        'statut' => $status,
        'priorite' => 2,
        'date_demande' => '2026-01-01 08:00:00',
        'date_planifiee' => $start,
        'date_fin_planifiee' => $end,
        'date_debut' => $realStart,
        'date_fin' => $realEnd,
        'cout_main_oeuvre' => '0.00',
        'cout_total' => '0.00',
        'client_id' => $clientId,
        'categorie_id' => $categoryId,
        'technicien_id' => $technicianId,
    ]);
    return (int) $db->lastInsertId();
}

$kernel = new Kernel('test', false);
$kernel->boot();
$container = $kernel->getContainer();
$db = $container->get('doctrine')->getConnection();
$database = (string) $db->fetchOne('SELECT DATABASE()');
if (!str_contains($database, 'adminmodules_test')) {
    throw new RuntimeException('Refusing to run fixtures outside the isolated admin-modules test database.');
}

$em = $container->get('doctrine')->getManager();
$logger = new NullLogger();
$conflicts = new PlanningConflictService($db);
$specialites = new SpecialiteManager($db, $logger);
$categories = new CategorieInterventionManager($db, $logger);
$disponibilites = new DisponibiliteManager($db, $em, $conflicts, $logger);
$directory = new TechnicienDirectory($db);
$db->beginTransaction();

try {
    $db->insert('app_user', [
        'email' => 'admin-modules@example.invalid',
        'password' => 'test-only',
        'roles' => json_encode([User::ROLES['admin']]),
        'actif' => 1,
        'created_at' => '2026-01-01 08:00:00',
        'prenom' => 'Admin',
        'nom' => 'Test',
    ]);
    $adminId = (int) $db->lastInsertId();
    $db->insert('app_user', [
        'email' => 'technician-modules@example.invalid',
        'password' => 'test-only',
        'roles' => json_encode([User::ROLES['technicien']]),
        'actif' => 1,
        'created_at' => '2026-01-01 08:00:00',
        'prenom' => 'Samira',
        'nom' => 'Test',
        'departement' => 'IT',
    ]);
    $technicianUserId = (int) $db->lastInsertId();
    $db->insert('app_user', [
        'email' => 'client-modules@example.invalid',
        'password' => 'test-only',
        'roles' => json_encode([User::ROLES['client']]),
        'actif' => 1,
        'created_at' => '2026-01-01 08:00:00',
    ]);
    $clientUserId = (int) $db->lastInsertId();
    $db->insert('technicien', [
        'user_id' => $technicianUserId,
        'matricule' => 'TEST-MODULES-1',
        'specialite' => 'Ancienne valeur',
        'disponible' => 1,
        'tarif_horaire' => '0.00',
    ]);
    $technicianId = (int) $db->lastInsertId();
    $db->insert('client', ['user_id' => $clientUserId, 'type_client' => 'particulier']);
    $clientId = (int) $db->lastInsertId();
    $actor = $em->find(User::class, $adminId);

    verify(!$specialites->save(null, 'Réseaux informatiques', 'Spécialité de test', $adminId), 'specialty creation');
    $firstSpecialtyId = (int) $db->fetchOne('SELECT id FROM specialite WHERE nom=?', ['Réseaux informatiques']);
    verify(isset($specialites->save(null, '  RÉSEAUX   INFORMATIQUES ', '', $adminId)['nom']), 'case and whitespace duplicate rejected');
    verify(!$specialites->save($firstSpecialtyId, 'Réseaux et systèmes', 'Modifiée', $adminId), 'specialty update');
    $specialtyIds = array_map('intval', $db->fetchFirstColumn('SELECT id FROM specialite ORDER BY id'));
    verify(count($specialtyIds) === 1, 'legacy specialties retained without fake migration data');
    verify($specialites->listing('Réseaux', '', 'name', 1)['total'] === 1, 'specialty search');
    verify(!$specialites->save(null, 'Support technique', '', $adminId), 'second specialty creation');
    $secondSpecialtyId = (int) $db->fetchOne('SELECT id FROM specialite WHERE nom=?', ['Support technique']);
    verify(!$specialites->save(null, 'Télécommunications', '', $adminId), 'third specialty creation');
    $thirdSpecialtyId = (int) $db->fetchOne('SELECT id FROM specialite WHERE nom=?', ['Télécommunications']);
    $specialites->updateTechnicianSpecialties($technicianId, [$specialtyIds[0], $secondSpecialtyId], $adminId);
    verify(count($specialites->technicianSpecialties($technicianId)) === 2, 'multiple specialty assignment');
    $specialites->updateTechnicianSpecialties($technicianId, [$specialtyIds[0]], $adminId);
    verify(count($specialites->technicianSpecialties($technicianId)) === 1, 'specialty removal');
    verify($directory->listing([])['count'] === 1, 'technician directory availability calculation');

    $categoryInput = [
        'nom' => 'Assistance réseau',
        'description' => 'Catégorie de test',
        'priorite_defaut' => '3',
        'specialites' => [(string) $specialtyIds[0]],
        '_token' => 'test',
    ];
    verify(!$categories->save(null, $categoryInput, $adminId), 'category creation');
    $categoryId = (int) $db->fetchOne('SELECT id FROM categorie_intervention WHERE nom=?', ['Assistance réseau']);
    $duplicateCategory = $categoryInput;
    $duplicateCategory['nom'] = 'ASSISTANCE   RÉSEAU';
    verify(isset($categories->save(null, $duplicateCategory, $adminId)['_']), 'duplicate category rejected');
    $categoryInput['priorite_defaut'] = '4';
    verify(!$categories->save($categoryId, $categoryInput, $adminId), 'category update and priority validation');
    verify($categories->listing('', '', 'name', 1)['total'] === 1, 'category filtering and pagination');
    $firstInterventionId = addIntervention($db, $clientId, $categoryId, $technicianId, 'planifiee', '2030-01-02 09:00:00', '2030-01-02 11:00:00');
    addIntervention($db, $clientId, $categoryId, $technicianId, 'annulee', '2030-01-10 09:00:00', '2030-01-10 11:00:00');
    addIntervention($db, $clientId, $categoryId, $technicianId, 'terminee', '2030-01-10 09:00:00', '2030-01-10 11:00:00');
    addIntervention($db, $clientId, $categoryId, $technicianId, 'planifiee', '2030-01-20 10:00:00', null);
    addIntervention($db, $clientId, $categoryId, $technicianId, 'planifiee', '2030-01-04 23:00:00', '2030-01-05 02:00:00');
    addIntervention($db, $clientId, $categoryId, $technicianId, 'planifiee', '2030-01-06 08:00:00', '2030-01-08 18:00:00');
    $categories->changeState($categoryId, 'deactivate', $adminId);
    $categories->changeState($categoryId, 'activate', $adminId);
    $categories->changeState($categoryId, 'archive', $adminId);
    verify((int) $db->fetchOne('SELECT COUNT(*) FROM intervention WHERE categorie_id=?', [$categoryId]) === 6, 'archived category retains intervention history');
    $categories->changeState($categoryId, 'restore', $adminId);
    $categories->changeState($categoryId, 'activate', $adminId);
    verify($categories->options() !== [], 'category restored');

    $base = slot('2030-01-02 09:00');
    verify(!PlanningConflictService::overlaps(slot('2030-01-02 08:00'), slot('2030-01-02 09:00'), $base, slot('2030-01-02 11:00')), 'adjacent start boundary allowed');
    verify(PlanningConflictService::overlaps(slot('2030-01-02 08:00'), slot('2030-01-02 10:00'), $base, slot('2030-01-02 11:00')), 'partial overlap detected');
    verify(PlanningConflictService::overlaps($base, slot('2030-01-02 11:00'), $base, slot('2030-01-02 11:00')), 'identical interval conflict detected');
    verify(!PlanningConflictService::overlaps(slot('2030-01-02 11:00'), slot('2030-01-02 12:00'), $base, slot('2030-01-02 11:00')), 'adjacent end boundary allowed');
    verify(!$conflicts->checkSlot($technicianId, slot('2030-01-02 08:00'), slot('2030-01-02 09:00'))['hasConflict'], 'free adjacent slot');
    verify($conflicts->checkSlot($technicianId, slot('2030-01-02 10:00'), slot('2030-01-02 12:00'))['type'] === 'intervention', 'partial conflict refused');
    verify($conflicts->checkSlot($technicianId, slot('2030-01-02 08:00'), slot('2030-01-02 12:00'))['hasConflict'], 'total overlap refused');
    verify(!$conflicts->checkSlot($technicianId, slot('2030-01-10 09:00'), slot('2030-01-10 10:00'))['hasConflict'], 'cancelled and completed interventions ignored');
    verify($conflicts->checkSlot($technicianId, slot('2030-01-20 11:00'), slot('2030-01-20 12:00'))['type'] === 'missing_end_time', 'missing end handled conservatively');
    verify($conflicts->checkSlot($technicianId, slot('2030-01-05 01:00'), slot('2030-01-05 03:00'))['hasConflict'], 'overnight intervention overlap');
    verify($conflicts->checkSlot($technicianId, slot('2030-01-07 12:00'), slot('2030-01-07 13:00'))['hasConflict'], 'multi-day intervention overlap');
    verify($conflicts->checkSlot($technicianId, slot('2030-01-02 10:00'), slot('2030-01-02 12:00'), null, $firstInterventionId)['hasConflict'] === false, 'excluded intervention permits self-edit');
    verify($conflicts->checkSlot($technicianId, slot('2030-01-12 10:00'), slot('2030-01-12 11:00'), $categoryId)['available'], 'compatible specialty accepted');
    $db->beginTransaction();
    try {
        verify($conflicts->checkAndLock($technicianId, slot('2030-01-12 10:00'), slot('2030-01-12 11:00'))['available'], 'transactional conflict check');
        $db->commit();
    } catch (Throwable $e) {
        if ($db->isTransactionActive()) {
            $db->rollBack();
        }
        throw $e;
    }

    $categoryInput['nom'] = 'Autre catégorie';
    $categoryInput['specialites'] = [(string) $thirdSpecialtyId];
    verify(!$categories->save(null, $categoryInput, $adminId), 'incompatible category fixture');
    $otherCategoryId = (int) $db->fetchOne('SELECT id FROM categorie_intervention WHERE nom=?', ['Autre catégorie']);
    verify($conflicts->checkSlot($technicianId, slot('2030-01-12 10:00'), slot('2030-01-12 11:00'), $otherCategoryId)['type'] === 'specialty_mismatch', 'incompatible specialty refused');
    $malformedCategory = $categoryInput;
    $malformedCategory['nom'] = 'Catégorie invalide';
    $malformedCategory['specialites'] = ['bad-id'];
    verify(isset($categories->save(null, $malformedCategory, $adminId)['specialites']), 'malformed specialty identifier rejected');

    $absenceInput = [
        'technicien_id' => (string) $technicianId,
        'date_debut' => '2030-01-09T10:00',
        'date_fin' => '2030-01-09T12:00',
        'motif' => 'conge',
        'observation' => 'Test privé',
        '_token' => 'csrf-already-validated',
    ];
    verify(!$disponibilites->save(null, $absenceInput, $actor), 'future unavailability creation');
    $absenceId = (int) $db->fetchOne('SELECT MAX(id) FROM indisponibilite');
    verify($conflicts->checkSlot($technicianId, slot('2030-01-09 10:30'), slot('2030-01-09 11:00'))['type'] === 'unavailability', 'future absence blocks its interval');
    verify($directory->listing([])['rows'][0]['availability'] === 'available', 'future absence does not alter current availability');
    $absenceInput['date_debut'] = '2030-01-09T12:00';
    $absenceInput['date_fin'] = '2030-01-09T14:00';
    verify(!$disponibilites->save($absenceId, $absenceInput, $actor), 'unavailability update');
    verify(!$conflicts->checkSlot($technicianId, slot('2030-01-09 10:30'), slot('2030-01-09 11:00'))['hasConflict'], 'updated absence no longer blocks old interval');
    $disponibilites->cancel($absenceId, $actor);
    verify(!$conflicts->checkSlot($technicianId, slot('2030-01-09 12:00'), slot('2030-01-09 13:00'))['hasConflict'], 'cancelled absence no longer blocks planning');
    $trainingInput = $absenceInput;
    $trainingInput['date_debut'] = '2030-01-13T10:00';
    $trainingInput['date_fin'] = '2030-01-13T12:00';
    $trainingInput['motif'] = 'formation';
    verify(!$disponibilites->save(null, $trainingInput, $actor), 'training absence creation');
    $trainingId = (int) $db->fetchOne('SELECT MAX(id) FROM indisponibilite');
    verify($conflicts->checkSlot($technicianId, slot('2030-01-13 11:00'), slot('2030-01-13 12:00'))['type'] === 'unavailability', 'training blocks its planning slot');
    $disponibilites->cancel($trainingId, $actor);
    $pastInput = $absenceInput;
    $pastInput['date_debut'] = '2020-01-13T10:00';
    $pastInput['date_fin'] = '2020-01-13T12:00';
    verify(!$disponibilites->save(null, $pastInput, $actor), 'past absence retained as history');
    verify(!$conflicts->checkSlot($technicianId, slot('2029-01-13 10:30'), slot('2029-01-13 11:00'))['hasConflict'], 'ended absence does not block future allocations');
    $invalidInterval = $absenceInput;
    $invalidInterval['date_debut'] = '2030-01-14T12:00';
    $invalidInterval['date_fin'] = '2030-01-14T11:00';
    verify(isset($disponibilites->save(null, $invalidInterval, $actor)['date_fin']), 'invalid unavailability interval rejected');
    $db->update('technicien', ['disponible' => 0], ['id' => $technicianId]);
    verify($conflicts->checkSlot($technicianId, slot('2030-01-15 10:00'), slot('2030-01-15 11:00'))['type'] === 'declared_unavailable', 'declared unavailability respected');
    $db->update('technicien', ['disponible' => 1], ['id' => $technicianId]);
    $db->update('app_user', ['actif' => 0], ['id' => $technicianUserId]);
    verify($conflicts->checkSlot($technicianId, slot('2030-01-15 10:00'), slot('2030-01-15 11:00'))['type'] === 'account_inactive', 'disabled account excluded');
    $db->update('app_user', ['actif' => 1, 'archived_at' => '2026-01-01 09:00:00'], ['id' => $technicianUserId]);
    verify($conflicts->checkSlot($technicianId, slot('2030-01-15 10:00'), slot('2030-01-15 11:00'))['type'] === 'account_inactive', 'archived account excluded');
    $db->update('app_user', ['archived_at' => null], ['id' => $technicianUserId]);
    verify(PriorityLevels::isValid(4) && !PriorityLevels::isValid(5), 'priority mapping validation');

    $client = $em->find(User::class, $clientUserId);
    $technicianUser = $em->find(User::class, $technicianUserId);
    $adminPaths = ['/admin/specialites', '/admin/techniciens', '/admin/categories', '/admin/disponibilites', '/admin/planning'];
    foreach ($adminPaths as $path) {
        verify(requestAs($kernel, null, $path)->getStatusCode() === 302, "anonymous denied $path");
        verify(requestAs($kernel, $client, $path)->getStatusCode() === 403, "client denied $path");
        verify(requestAs($kernel, $technicianUser, $path)->getStatusCode() === 403, "technician denied $path");
        verify(requestAs($kernel, $actor, $path)->getStatusCode() === 200, "admin can view $path");
    }
    verify(requestAs($kernel, $actor, '/admin/categories', 'POST', ['nom' => 'No CSRF'])->getStatusCode() === 403, 'category CSRF protection');
} finally {
    $em->clear();
    if ($db->isTransactionActive()) {
        $db->rollBack();
    }
    $kernel->shutdown();
}
