<?php
declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\AdminUsers;
use App\Service\{AccountEditor,AccountManager};
use App\Service\{SpecialiteManager,TechnicienDirectory};
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\{CurrentUser,IsGranted};

#[IsGranted('ROLE_ADMIN')]
#[Route('/admin', requirements:['id'=>'\d+'])]
final class AdminUserController extends AbstractController
{
    private const LABELS = ['roles'=>AdminUsers::ROLES,'states'=>AdminUsers::STATES,'actions'=>AccountManager::ACTIONS];

    public function __construct(
        private readonly AdminUsers $users,
        private readonly AccountManager $manager,
        private readonly AccountEditor $editor,
        private readonly TechnicienDirectory $technicians,
        private readonly SpecialiteManager $specialites
    ) {}

    #[Route('/users', name:'admin_users', methods:['GET'])]
    #[Route('/clients', name:'admin_clients', defaults:['scope'=>'client'], methods:['GET'])]
    #[Route('/techniciens', name:'admin_technicians', defaults:['scope'=>'technicien'], methods:['GET'])]
    #[Route('/users/archives', name:'admin_archives', methods:['GET'])]
    public function index(Request $request, #[CurrentUser] User $actor): Response
    {
        $archive = $request->attributes->get('_route')==='admin_archives';
        $scope = $request->attributes->get('scope','');
        $directory = $scope ? $request->attributes->get('_route') : 'admin_users';
        if ($scope === 'technicien') {
            try {
                $data = $this->technicians->listing($request->query->all());
            } catch (\InvalidArgumentException $e) {
                throw $this->createBadRequestException($e->getMessage());
            }
            return $this->render('admin/techniciens/index.html.twig', $data + [
                'title' => 'Techniciens',
                'name' => trim(($actor->getPrenom() ?? '').' '.($actor->getNom() ?? '')) ?: 'Administrateur',
                'unread' => $this->users->summary($actor->getId())['unread'],
                'specialties' => $this->specialites->options(),
            ])->setPrivate()->setCache(['no_store' => true]);
        }
        $input = clone $request->query;
        if ($scope) {
            $input->set('role',$scope);
        } elseif (!$request->isXmlHttpRequest() && in_array($input->getString('role'),['client','technicien'],true)) {
            $role = $input->getString('role');
            $input->remove('role');
            if ($archive && !$input->has('status')) $input->set('status','archived');
            return $this->redirectToRoute($role==='client'?'admin_clients':'admin_technicians',$input->all());
        }
        $data = $this->users->listing($input,$archive) + compact('scope','directory');
        if ($scope) unset($data['filters']['role']);
        $view = $request->isXmlHttpRequest() ? '_results' : 'index';
        if ($view==='index') $data += $this->users->summary($actor->getId(),$scope);
        return $this->page($view,$data);
    }

    #[Route('/users/{id}', name:'admin_user', methods:['GET'])]
    #[Route('/users/{id}/edit', name:'admin_user_edit', methods:['GET','POST'])]
    #[Route('/users/{id}/{action}', name:'admin_user_action', requirements:['action'=>'activate|deactivate|archive|restore'], methods:['POST'])]
    public function account(Request $request, #[CurrentUser] User $actor, int $id): Response
    {
        $edit = $request->attributes->get('_route')==='admin_user_edit';
        $action = $edit ? 'edit' : $request->attributes->get('action','');
        $account = $this->users->find($id);
        if (!$account) {
            if ($request->isMethod('POST')) $this->manager->audit($actor->getId(),$id,$action,'absent');
            throw $this->createNotFoundException();
        }
        $revision = $this->manager->revision($account);
        $fields = $this->editor->fields($account);
        $values = $account;
        $errors = [];
        if ($request->isMethod('POST')) {
            $input = $request->request->all();
            $token = $input['_token'] ?? null;
            unset($input['_token']);
            if (!is_string($token) || !$this->isCsrfTokenValid("users.$action.$id.$revision",$token)) {
                $this->manager->audit($actor->getId(),$id,$action,'jeton invalide ou données périmées');
                return new Response('Formulaire expiré ou compte modifié. Actualisez la page.',403,['Cache-Control'=>'no-store']);
            }
            $errors = $this->manager->change($actor,$account,$action,$input);
            if (!$errors) {
                $message = match ($action) {
                    'edit'=>'Modifications enregistrées.', 'activate'=>'Compte activé.', 'deactivate'=>'Compte désactivé.',
                    'archive'=>'Compte archivé.', 'restore'=>'Compte restauré. Il reste désactivé.',
                };
                $this->addFlash('success',$message);
                if ($request->isXmlHttpRequest()) return new Response(null,204,['Cache-Control'=>'no-store']);
                return $this->redirectToRoute($action==='archive'?'admin_archives':'admin_users',[],303);
            }
            foreach ($fields as $key=>$_) $values[$key]=is_string($input[$key] ?? null)?$input[$key]:'';
        }
        $data = compact('account','revision','fields','values','errors','edit');
        return $this->page('account',$data,$errors?422:200);
    }

    private function page(string $view,array $data,int $status=200): Response
    {
        $response = $this->render("users/$view.html.twig",$data+self::LABELS,new Response('', $status));
        $response->setVary('X-Requested-With');
        $response->headers->set('Referrer-Policy','no-referrer');
        return $response->setPrivate()->setCache(['no_store'=>true]);
    }
}
