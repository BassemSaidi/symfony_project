<?php
declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\ClientRequests;
use App\Service\PriorityLevels;
use App\Service\Client\{RequestService,ClientForm,PrivateImages};
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\{CurrentUser,IsGranted};

#[IsGranted('ROLE_CLIENT')]
#[Route('/client',requirements:['id'=>'\d+','slot'=>'[0-4]'])]
final class ClientController extends AbstractController
{
    public function __construct(private readonly ClientRequests $requests) {}

    private function page(string $view,User $user,array $data): Response
    {
        $response=$this->render("client/$view.html.twig",$data+[
            'unread'=>$this->requests->unread($user),'states'=>ClientRequests::STATES,'levels'=>PriorityLevels::LEVELS,
        ]);
        $response->setVary('X-Requested-With');
        return $response->setPrivate()->setCache(['no_store'=>true]);
    }

    #[Route('/dashboard',name:'space_client',methods:['GET'])]
    public function dashboard(#[CurrentUser] User $user): Response
    {
        $id=$this->requests->profile($user)['id'];
        $now = new \DateTimeImmutable('now', new \DateTimeZone('Africa/Tunis'));
        if (class_exists(\IntlDateFormatter::class)) {
            $today = ucfirst((new \IntlDateFormatter('fr_FR', \IntlDateFormatter::FULL, \IntlDateFormatter::NONE, 'Africa/Tunis'))->format($now));
        } else {
            $days = ['Sunday'=>'dimanche','Monday'=>'lundi','Tuesday'=>'mardi','Wednesday'=>'mercredi','Thursday'=>'jeudi','Friday'=>'vendredi','Saturday'=>'samedi'];
            $months = ['January'=>'janvier','February'=>'février','March'=>'mars','April'=>'avril','May'=>'mai','June'=>'juin','July'=>'juillet','August'=>'août','September'=>'septembre','October'=>'octobre','November'=>'novembre','December'=>'décembre'];
            $today = $days[$now->format('l')].' '.$now->format('j').' '.$months[$now->format('F')].' '.$now->format('Y');
        }
        return $this->page('dashboard',$user,[
            'counts'=>$this->requests->counts($id),'rows'=>$this->requests->listing($id)['rows'],
            'upcoming'=>$this->requests->upcoming($id),'notices'=>$this->requests->notices($user),
            'today'=>$today,
        ]);
    }

    #[Route('/profil',name:'client_profile',methods:['GET','POST'])]
    public function profile(Request $request,#[CurrentUser] User $user,ClientForm $form): Response
    {
        $profile=$this->requests->profile($user);
        $values=$profile;
        $errors=[];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('profile.'.$user->getId(),$request->request->getString('_token'))) throw $this->createAccessDeniedException();
            [$values,$errors]=$form->profile($user,$request->request->all());
            if (!$errors) {
                $this->addFlash('client','Vos informations ont été enregistrées.');
                return $this->redirectToRoute('client_profile',[],303);
            }
        }
        return $this->page('profile',$user,compact('profile','values','errors'));
    }

    #[Route('/demandes/nouvelle',name:'client_new',methods:['GET','POST'])]
    public function create(Request $request,#[CurrentUser] User $user,RequestService $service): Response
    {
        $result=$service->wizard($request,$user);
        if (isset($result['sent'])) return $this->redirectToRoute('client_request',['id'=>$result['sent']],303);
        if (isset($result['cancel'])) return $this->redirectToRoute('space_client',[],303);
        return $this->page('new',$user,$result);
    }

    #[Route('/demandes',name:'client_requests',methods:['GET'])]
    public function listing(Request $request,#[CurrentUser] User $user): Response
    {
        $id=$this->requests->profile($user)['id'];
        $data=$this->requests->listing($id,$request->query);
        $data['categories']=$this->requests->usedCategories($id);
        if ($request->isXmlHttpRequest()) return $this->page('_results',$user,$data);
        return $this->page('list',$user,$data+['counts'=>$this->requests->counts($id)]);
    }

    #[Route('/demandes/{id}',name:'client_request',methods:['GET'])]
    public function show(Request $request,#[CurrentUser] User $user,int $id): Response
    {
        $row=$this->requests->one($this->requests->profile($user)['id'],$id);
        $sent=$request->getSession()->remove('sent.'.$user->getId())===$id;
        return $this->page('show',$user,compact('row','sent'));
    }

    #[Route('/demandes/{id}/photos/{slot}',name:'client_photo',methods:['GET'])]
    #[Route('/demandes/brouillon/photos/{slot}',name:'client_preview',methods:['GET'])]
    public function photo(Request $request,#[CurrentUser] User $user,PrivateImages $images,int $slot,?int $id=null): Response
    {
        $owner=$this->requests->profile($user)['id'];
        $files=$id===null ? ($request->getSession()->get('draft.'.$user->getId())['files']??[])
            : ($this->requests->one($owner,$id)['details']['files']??[]);
        if (!isset($files[$slot])) throw $this->createNotFoundException();
        return $images->response($files[$slot],$id===null);
    }
}
