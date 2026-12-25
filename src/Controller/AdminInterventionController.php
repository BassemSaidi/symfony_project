<?php
declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\{AdminUsers,InterventionDirectory};
use App\Service\{InterventionWorkflow as Flow,PriorityLevels,TechnicianSlots};
use App\Service\Client\PrivateImages;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response,ResponseHeaderBag};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\{CurrentUser,IsGranted};

#[Route('/admin',requirements:['id'=>'\d+'])]
#[IsGranted('ROLE_ADMIN')]
final class AdminInterventionController extends AbstractController
{
    public function __construct(private readonly InterventionDirectory $directory, private readonly AdminUsers $users, private readonly TechnicianSlots $slots) {}

    private function page(string $view,User $actor,array $data): Response
    {
        $data+=['title'=>'Gestion des interventions','states'=>Flow::STATES,'actions'=>Flow::ACTIONS,'levels'=>PriorityLevels::LEVELS,
            'name'=>trim($actor->getPrenom().' '.$actor->getNom())?:'Administrateur'];
        if (!str_starts_with($view,'_')) $data['unread']=$this->users->summary($actor->getId())['unread'];
        $response=$this->render("admin/interventions/$view.html.twig",$data);
        $response->setVary('X-Requested-With');
        $response->headers->set('Referrer-Policy','no-referrer');
        return $response->setPrivate()->setCache(['no_store'=>true]);
    }

    #[Route('/interventions',name:'admin_interventions',methods:['GET'])]
    #[Route('/reaffectations',name:'admin_reassign',methods:['GET'])]
    public function index(Request $request,#[CurrentUser] User $user): Response
    {
        $refused=$request->attributes->get('_route')==='admin_reassign';
        $data=$this->directory->search($request->query,$refused);
        $data+=['options'=>$this->directory->options(),'refused'=>$refused,'route'=>$request->attributes->get('_route')];
        if ($request->isXmlHttpRequest()) return $this->page('_results',$user,$data);
        if ($refused) $data['title']='Interventions à réaffecter';
        return $this->page('index',$user,$data+['counts'=>$this->directory->counts()]);
    }

    #[Route('/interventions/{id}',name:'admin_intervention',methods:['GET'])]
    #[Route('/interventions/{id}/historique',name:'admin_intervention_history',methods:['GET'])]
    public function show(int $id,#[CurrentUser] User $user): Response
    {
        $row=$this->directory->find($id);
        $events=$this->directory->history($id);
        return $this->page('show',$user,compact('row','events')+['revision'=>Flow::revision($row)]);
    }

    #[Route('/interventions/{id}/photos/{slot}',name:'admin_intervention_photo',requirements:['slot'=>'[0-4]'],methods:['GET'])]
    public function image(int $id,int $slot,PrivateImages $images,Request $request): Response
    {
        $file=$this->directory->find($id)['details']['files'][$slot]??null;
        if (!$file) throw $this->createNotFoundException();
        $response=$images->response($file,false);
        if ($request->query->getBoolean('download')) $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT,"INT-$id-$slot.webp");
        return $response;
    }

    #[Route('/interventions/{id}/techniciens',name:'admin_candidates',methods:['GET'])]
    #[Route('/planning/disponibilites',name:'admin_slot_options',methods:['GET'])]
    public function choose(Request $request,#[CurrentUser] User $user,?int $id=null): Response
    {
        if ($id===null && !$request->query->has('id')) return $this->redirectToRoute('admin_disponibilites');
        $id??=$request->query->getInt('id');
        $row=$this->directory->find($id);
        if (!$row['slot']) throw $this->createAccessDeniedException();
        $now=Flow::now();
        $old=$row['date_planifiee']?new \DateTimeImmutable($row['date_planifiee'],$now->getTimezone()):null;
        $start=$old && $old>$now?$old:$now->modify('tomorrow 09:00');
        $end=$old===$start && $row['date_fin_planifiee']?new \DateTimeImmutable($row['date_fin_planifiee'],$now->getTimezone()):$start->modify('+1 hour');
        $input=['start'=>$request->query->getString('start',$start->format('Y-m-d\TH:i')),'end'=>$request->query->getString('end',$end->format('Y-m-d\TH:i'))];
        $error='';
        try {
            [$start,$end]=$this->slots->parse($input);
        } catch (\DomainException $e) {
            $error=$e->getMessage();
        }
        $people=$error?[]:$this->slots->candidates($row,$start,$end);
        $events=$this->directory->history($id);
        return $this->page('choose',$user,compact('row','events','input','people','error')+['revision'=>Flow::revision($row),'resume'=>$request->query->has('start')]);
    }

    #[Route('/planning/verifier-conflits',name:'admin_slot_check',methods:['POST'])]
    public function check(Request $request): Response
    {
        $p=$request->request;
        $id=$p->getInt('id');
        if (!$this->isCsrfTokenValid("slot.$id",$p->getString('_token'))) throw $this->createAccessDeniedException();
        $row=$this->directory->find($id);
        try {
            [$start,$end]=$this->slots->parse(['start'=>$p->getString('start'),'end'=>$p->getString('end')]);
            $result=$this->slots->check($row,$p->getInt('technician'),$start,$end);
        } catch (\DomainException $e) {
            $result=['available'=>false,'message'=>$e->getMessage(),'alternatives'=>[]];
        }
        return $this->json($result,200,['Cache-Control'=>'private, no-store']);
    }

    #[Route('/interventions/{id}/{action}',name:'admin_intervention_change',requirements:['action'=>'priorite|affecter|planifier|replanifier|reaffecter|annuler'],methods:['POST'])]
    public function change(int $id,string $action,Request $request,#[CurrentUser] User $user,Flow $flow): Response
    {
        $p=$request->request;
        $revision=$p->getString('revision');
        if (!preg_match('/^[a-f0-9]{64}$/D',$revision) || !$this->isCsrfTokenValid("intervention.$id.$action.$revision",$p->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $input=$p->all();
        if (array_diff(array_keys($input),['_token','revision','priority','technician','start','end','note','confirm']) || array_filter($input,'is_array')) {
            throw $this->createAccessDeniedException();
        }
        try {
            $flow->apply($user,$id,$action,$input);
            $this->addFlash('work_ok',"Intervention INT-$id mise à jour.");
        } catch (\DomainException $e) {
            $this->addFlash('work_error',$e->getMessage());
        } catch (\Throwable) {
            $this->addFlash('work_error','Modification impossible. Vérifiez le planning puis réessayez.');
        }
        return $this->redirectToRoute('admin_intervention',['id'=>$id],303);
    }
}
