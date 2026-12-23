<?php
namespace App\Controller;

use App\Entity\User;
use App\Service\DashboardStatistics;
use App\Repository\DashboardInterventions;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\{CurrentUser, IsGranted};

#[IsGranted('ROLE_ADMIN')]
final class AdminDashboardController extends AbstractController
{
    #[Route('/admin/dashboard', name: 'space_admin', methods: ['GET'])]
    public function __invoke(Request $request, #[CurrentUser] User $user, DashboardStatistics $stats, DashboardInterventions $list): Response
    {
        $input = $request->query;
        $period = $input->getString('period', '30j');
        if (!isset(DashboardStatistics::PERIODS[$period])) {
            $period = '30j';
        }
        $q = mb_substr(trim($input->getString('q')), 0, 80);
        $status = $input->getString('status');
        $sort = $input->getString('sort') === 'asc' ? 'asc' : 'desc';
        $summary = $stats->overview($user->getId());
        if (!array_key_exists($status, $summary['statuses'])) {
            $status = '';
        }
        $filters = compact('q', 'status', 'sort', 'period');

        return $this->render('dashboard/admin.html.twig', $summary + [
            'filters' => $filters,
            'periods' => DashboardStatistics::PERIODS,
            'charts' => $stats->charts($period),
            'listing' => $list->search($q, $status, $sort, $input->getInt('page', 1)),
        ])->setPrivate()->setCache(['no_store' => true]);
    }
}
