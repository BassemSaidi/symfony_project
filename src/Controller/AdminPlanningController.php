<?php
declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\AdminUsers;
use App\Service\{PlanningConflictService, SpecialiteManager};
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{JsonResponse, Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\{CurrentUser, IsGranted};

#[IsGranted('ROLE_ADMIN')]
final class AdminPlanningController extends AbstractController
{
    private const TIMEZONE = 'Africa/Tunis';

    #[Route('/admin/planning', name: 'admin_planning', methods: ['GET'])]
    public function index(
        Request $request,
        #[CurrentUser] User $actor,
        Connection $db,
        SpecialiteManager $specialites,
        AdminUsers $users
    ): Response {
        $technicians = $db->fetchAllAssociative(<<<'SQL'
            SELECT t.id,t.matricule,u.prenom,u.nom
            FROM technicien t JOIN app_user u ON u.id=t.user_id
            ORDER BY u.nom,u.prenom,t.matricule
            SQL);
        return $this->render('admin/planning/index.html.twig', [
            'title' => 'Planning',
            'technicians' => $technicians,
            'categories'=>$db->fetchAllKeyValue('SELECT id,nom FROM categorie_intervention ORDER BY nom'),
            'levels'=>\App\Service\PriorityLevels::LEVELS,
            'states'=>\App\Service\InterventionWorkflow::STATES,
            'pending'=>$db->fetchAllKeyValue("SELECT id,titre FROM intervention WHERE statut IN ('en_attente','affectee','refusee') AND date_debut IS NULL AND date_fin IS NULL ORDER BY priorite DESC,date_demande LIMIT 100"),
            'specialties' => $specialites->options(),
            'filters' => [
                'technicien' => $request->query->getString('technicien'),
                'specialite' => $request->query->getString('specialite'),
            ],
            'unread' => $users->summary((int) $actor->getId())['unread'],
            'name' => trim(($actor->getPrenom() ?? '').' '.($actor->getNom() ?? '')) ?: 'Administrateur',
        ])->setPrivate()->setCache(['no_store' => true]);
    }

    #[Route('/admin/planning/evenements', name: 'admin_planning_events', methods: ['GET'])]
    public function events(Request $request, Connection $db): JsonResponse
    {
        $zone = new \DateTimeZone(self::TIMEZONE);
        $start = self::parseDate($request->query->get('start'), $zone);
        $end = self::parseDate($request->query->get('end'), $zone);
        if (!$start || !$end || $end <= $start || $end->diff($start)->days > 63) {
            return new JsonResponse(['error' => 'Période de calendrier invalide.'], 400, ['Cache-Control' => 'no-store']);
        }
        $technician = $request->query->getString('technicien');
        $specialty = $request->query->getString('specialite');
        $kind = $request->query->getString('type');
        $availability = $request->query->getString('disponibilite');
        if (($technician !== '' && (!ctype_digit($technician) || (int) $technician < 1))
            || ($specialty !== '' && (!ctype_digit($specialty) || (int) $specialty < 1))
            || !in_array($kind, ['', 'intervention', 'indisponibilite'], true)
            || !in_array($availability, ['', 'available', 'unavailable'], true)) {
            return new JsonResponse(['error' => 'Filtre de calendrier invalide.'], 400, ['Cache-Control' => 'no-store']);
        }
        $params=[$end->format('Y-m-d H:i:s'),$start->format('Y-m-d H:i:s'),$start->format('Y-m-d H:i:s')];
        $workFilters=[];
        foreach (['statut'=>'statut','priorite'=>'priorite','categorie'=>'categorie_id'] as $key=>$column) {
            $value=$request->query->getString($key);
            if ($value==='') continue;
            if ($key==='statut' ? !isset(\App\Service\InterventionWorkflow::STATES[$value]) : !ctype_digit($value)) {
                return new JsonResponse(['error'=>'Filtre invalide.'],400);
            }
            $workFilters[]='i.'.$column.'=?';
            $params[]=$value;
        }
        $events = [];
        if ($kind !== 'indisponibilite') {
            $where = [
                'COALESCE(i.date_planifiee,i.date_debut) IS NOT NULL',
                'COALESCE(i.date_planifiee,i.date_debut)<?',
                '(COALESCE(i.date_fin_planifiee,i.date_fin)>? OR (COALESCE(i.date_fin_planifiee,i.date_fin) IS NULL AND COALESCE(i.date_planifiee,i.date_debut)>=?))',
            ];
            if ($specialty !== '') {
                $where[] = 'EXISTS (SELECT 1 FROM technicien_specialite ts WHERE ts.technicien_id=t.id AND ts.specialite_id='.(int) $specialty.')';
            }
            if ($technician !== '') {
                $where[] = 'i.technicien_id='.(int) $technician;
            }
            if ($availability === 'available') {
                $where[] = 't.disponible=1 AND u.actif=1 AND u.archived_at IS NULL';
            } elseif ($availability === 'unavailable') {
                $where[] = '(t.disponible=0 OR u.actif=0 OR u.archived_at IS NOT NULL)';
            }
            $whereSql = implode(' AND ', array_merge($where,$workFilters));
            $items = $db->fetchAllAssociative(<<<SQL
                SELECT i.technicien_id,i.priorite,i.id,i.titre,i.statut,i.date_planifiee,i.date_fin_planifiee,i.date_debut,i.date_fin,
                    c.nom categorie,t.id technician_id,t.matricule,u.prenom,u.nom
                FROM intervention i
                JOIN categorie_intervention c ON c.id=i.categorie_id
                LEFT JOIN technicien t ON t.id=i.technicien_id
                LEFT JOIN app_user u ON u.id=t.user_id
                WHERE $whereSql
                ORDER BY COALESCE(i.date_planifiee,i.date_debut),i.id
                LIMIT 1000
                SQL, $params);
            foreach ($items as $item) {
                $status = (string) $item['statut'];
                $events[] = [
                    'id' => 'intervention-'.$item['id'],
                    'title' => $item['titre'],
                    'start' => self::iso($item['date_planifiee'] ?: $item['date_debut'], $zone),
                    'end' => self::iso($item['date_fin_planifiee'] ?: $item['date_fin'], $zone),
                    'color' => match ($status) {
                        'en_cours' => '#d97706',
                        'terminee', 'cloturee' => '#078262',
                        'annulee', 'refusee' => '#738198',
                        default => '#176de0',
                    },
                    'extendedProps' => [
                        'kind' => 'intervention',
                        'detailUrl'=>$this->generateUrl('admin_intervention',['id'=>$item['id']]),
                        'editUrl'=>\App\Service\InterventionWorkflow::display($item)['slot'] ? $this->generateUrl('admin_candidates',['id'=>$item['id']]) : null,
                        'priority'=>\App\Service\PriorityLevels::label((int)$item['priorite']),
                        'status' => $status,
                        'category' => $item['categorie'],
                        'technician' => trim(($item['prenom'] ?? '').' '.($item['nom'] ?? '')) ?: ($item['matricule'] ?? 'Non affecté'),
                    ],
                ];
            }
        }
        if ($kind !== 'intervention' && !$workFilters) {
            $where = ['d.date_debut<?', 'd.date_fin>?'];
            if ($specialty !== '') {
                $where[] = 'EXISTS (SELECT 1 FROM technicien_specialite ts WHERE ts.technicien_id=t.id AND ts.specialite_id='.(int) $specialty.')';
            }
            if ($technician !== '') {
                $where[] = 'd.technicien_id='.(int) $technician;
            }
            if ($availability === 'available') {
                $where[] = 't.disponible=1 AND u.actif=1 AND u.archived_at IS NULL';
            } elseif ($availability === 'unavailable') {
                $where[] = '(t.disponible=0 OR u.actif=0 OR u.archived_at IS NOT NULL)';
            }
            $whereSql = implode(' AND ', $where);
            $items = $db->fetchAllAssociative(<<<SQL
                SELECT d.id,d.date_debut,d.date_fin,d.motif,d.statut,t.matricule,u.prenom,u.nom
                FROM indisponibilite d
                JOIN technicien t ON t.id=d.technicien_id
                JOIN app_user u ON u.id=t.user_id
                WHERE $whereSql
                ORDER BY d.date_debut,d.id
                LIMIT 1000
                SQL, [$end->format('Y-m-d H:i:s'), $start->format('Y-m-d H:i:s')]);
            foreach ($items as $item) {
                $motif = (string) $item['motif'];
                $events[] = [
                    'id' => 'absence-'.$item['id'],
                    'title' => match ($motif) {
                        'conge' => 'Congé',
                        'formation' => 'Formation',
                        default => 'Indisponibilité',
                    },
                    'start' => self::iso($item['date_debut'], $zone),
                    'end' => self::iso($item['date_fin'], $zone),
                    'color' => $item['statut'] === 'annulee' ? '#738198' : match ($motif) {
                        'conge' => '#7852cf',
                        'formation' => '#0e9f9a',
                        default => '#dc3957',
                    },
                    'extendedProps' => [
                        'kind' => 'indisponibilite',
                        'status' => $item['statut'],
                        'technician' => trim(($item['prenom'] ?? '').' '.($item['nom'] ?? '')) ?: $item['matricule'],
                        'editUrl' => $item['statut'] === 'active' ? $this->generateUrl('admin_disponibilite_edit', ['id' => $item['id']]) : null,
                    ],
                ];
            }
        }
        $response = new JsonResponse($events);
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }

    #[Route('/admin/planning/verifier', name: 'admin_planning_check', methods: ['GET'])]
    public function check(Request $request, PlanningConflictService $conflicts): JsonResponse
    {
        $zone = new \DateTimeZone(self::TIMEZONE);
        $technicianRaw = $request->query->get('technicien');
        $categoryRaw = $request->query->get('categorie');
        $technicianId = is_string($technicianRaw) && ctype_digit($technicianRaw) ? (int) $technicianRaw : 0;
        $start = self::parseDate($request->query->get('start'), $zone);
        $end = self::parseDate($request->query->get('end'), $zone);
        $categoryId = $categoryRaw === null || $categoryRaw === '' ? null
            : (is_string($categoryRaw) && ctype_digit($categoryRaw) && (int) $categoryRaw > 0 ? (int) $categoryRaw : false);
        if ($technicianId < 1 || !$start || !$end || $end <= $start || $categoryId === false) {
            return new JsonResponse(['error' => 'Technicien et créneau valides requis.'], 400, ['Cache-Control' => 'no-store']);
        }
        $response = new JsonResponse($conflicts->checkSlot($technicianId, $start, $end, $categoryId));
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }

    private static function parseDate(mixed $value, \DateTimeZone $zone): ?\DateTimeImmutable
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}(?:T\d{2}:\d{2}(?::\d{2})?)?$/D', $value)) {
            return null;
        }
        $format = strlen($value) === 10 ? '!Y-m-d' : (strlen($value) === 16 ? '!Y-m-d\TH:i' : '!Y-m-d\TH:i:s');
        $date = \DateTimeImmutable::createFromFormat($format, $value, $zone);
        $errors = \DateTimeImmutable::getLastErrors();
        return $date && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) ? $date : null;
    }

    private static function iso(?string $value, \DateTimeZone $zone): ?string
    {
        return $value ? (new \DateTimeImmutable($value, $zone))->format(DATE_ATOM) : null;
    }

}
