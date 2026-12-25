<?php
declare(strict_types=1);

namespace App\Service\Client;

use App\Entity\{Client,CategorieIntervention,Intervention,ClientDemande,User};
use App\Repository\ClientRequests;
use App\Service\PriorityLevels;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Csrf\{CsrfToken,CsrfTokenManagerInterface};

final readonly class RequestService
{
    public function __construct(
        private EntityManagerInterface $em,
        private ClientRequests $requests,
        private PrivateImages $images,
        private ClientForm $form,
        private CsrfTokenManagerInterface $csrf,
    ) {}

    public function wizard(Request $request,User $user): array
    {
        $profile=$this->requests->profile($user);
        $categories=$this->requests->categories();
        $session=$request->getSession();
        $key='draft.'.$user->getId();
        $this->images->cleanup();
        $saved=array_intersect_key($profile,array_flip(['adresse','ville','code_postal','telephone']));
        $draft=$session->get($key);
        if (!$draft || $draft['expires']<time()) {
            $draft=['nonce'=>bin2hex(random_bytes(32)),'step'=>1,'files'=>[],'expires'=>time()+86400,
                'values'=>['source'=>$profile['adresse']?'saved':'other']+array_map('strval',$saved)];
        }
        $step=$draft['step'];
        $errors=[];
        $values=$draft['values'];
        $files=$draft['files'];
        $tokenId=$key.'.'.$draft['nonce'];
        if ($request->isMethod('POST')) {
            $input=$request->request->all();
            if (!$this->csrf->isTokenValid(new CsrfToken($tokenId,$request->request->getString('_token')))) throw new AccessDeniedHttpException();
            if (($input['revision']??null)!==($draft['revision']??'')) throw new AccessDeniedHttpException();
            $action=$request->request->getString('action','next');
            if ($action==='cancel') {
                $this->images->remove($files);
                $session->remove($key);
                $this->csrf->removeToken($tokenId);
                return ['cancel'=>true];
            }
            $fields=ClientForm::STEPS[$step];
            if (array_diff(array_keys($input),[...$fields,'action','revision','_token'])) throw new AccessDeniedHttpException();
            $values=$this->form->read($input,$fields)+$values;
            if ($step===3 && $values['source']==='saved' && $profile['adresse']) {
                foreach (['adresse','ville','code_postal'] as $keyName) {
                    if ($saved[$keyName]) $values[$keyName]=$saved[$keyName];
                }
            }
            if ($step===2) {
                if (preg_match('/^remove([0-4])$/D',$action,$match) && isset($files[$match[1]])) {
                    $this->images->remove(array_splice($files,(int)$match[1],1));
                }
                $uploads=$request->files->all('photos');
                if (count($files)+count($uploads)>5) $errors['photos']='Ajoutez cinq photos au maximum.';
                else {
                    try {
                        foreach ($uploads as $upload) $files[]=$this->images->store($upload);
                    } catch (\DomainException $e) {
                        $errors['photos']=$e->getMessage();
                    } catch (\Throwable) {
                        $errors['photos']='Le stockage est indisponible. Réessayez plus tard.';
                    }
                }
            }
            if (!$errors && preg_match('/^back([1-3])$/D',$action,$match) && (int)$match[1]<$step) {
                $step=(int)$match[1];
            } elseif ($action==='next' && $step<4) {
                $errors+=$this->form->validate($step,$values,$categories);
                if (!$errors) ++$step;
            } elseif ($step===4 && $action==='send') {
                foreach ([1,2,3,4] as $current) {
                    $errors=$this->form->validate($current,$values,$categories);
                    if ($errors) { $step=$current; break; }
                }
                if (!$errors) {
                    try {
                        $id=$this->send($user,$values,$files,$draft['nonce'],$draft['review']??[]);
                        $session->remove($key);
                        $session->set('sent.'.$user->getId(),$id);
                        $this->csrf->removeToken($tokenId);
                        $this->images->remove($files);
                        return ['sent'=>$id];
                    } catch (\DomainException $e) {
                        $errors['_']=$e->getMessage();
                    } catch (\Throwable) {
                        $errors['_']='Impossible d’envoyer la demande. Vos informations sont conservées.';
                    }
                }
            }
        }
        $category=$categories[$values['category']??0]??null;
        if ($step===4 && !$category) {
            $step=1;
            $errors['category']='Cette catégorie n’est plus disponible.';
        }
        $draft['review']=$step===4 ? $this->review($profile,$category) : [];
        $revision=bin2hex(random_bytes(16));
        $session->set($key,compact('step','values','files','revision')+$draft);
        return compact('profile','step','values','files','categories','category','saved','errors','tokenId','revision')+['regions'=>ClientForm::REGIONS];
    }

    private function review(array $profile,array $category): array
    {
        return [$profile['id'],$profile['prenom'],$profile['nom'],$profile['email'],$category['nom'],$category['priorite_defaut']];
    }

    private function send(User $user,array $data,array $files,string $nonce,array $review): int
    {
        $copied=[];
        $db=$this->em->getConnection();
        try {
            return $db->transactional(function() use($db,$user,$data,$files,$nonce,$review,&$copied) {
                $profile=$this->requests->profile($user,true);
                $client=$profile['id'];
                $existing=$db->fetchOne('SELECT d.intervention_id FROM client_demande d JOIN intervention i ON i.id=d.intervention_id WHERE i.client_id=? AND d.submission_key=?',[$client,$nonce]);
                if ($existing) return (int)$existing;
                $limit=$db->fetchOne('SELECT COUNT(*) FROM intervention WHERE client_id=? AND date_demande>=?',[$client,date('Y-m-d H:i:s',time()-3600)]);
                if ($limit>=10) throw new \DomainException('Vous avez atteint la limite de dix demandes par heure. Réessayez plus tard.');
                $category=$db->fetchAssociative('SELECT nom,priorite_defaut FROM categorie_intervention WHERE id=? AND active=1 AND archived_at IS NULL FOR UPDATE',[$data['category']]);
                if (!$category || !PriorityLevels::isValid((int)$category['priorite_defaut'])) throw new \DomainException('Veuillez sélectionner une autre catégorie.');
                if ($review!==$this->review($profile,$category)) throw new \DomainException('Des informations ont changé. Vérifiez le récapitulatif avant de confirmer.');
                foreach ($files as $file) {
                    $copied[]=$file;
                    $this->images->promote($file);
                }
                $entity=$this->em->find(CategorieIntervention::class,(int)$data['category']);
                $place=implode(', ',array_filter([$data['adresse'],$data['ville'],$data['code_postal'],$data['region']]));
                $work=new Intervention($this->em->getReference(Client::class,$client),$entity,$data['titre'],$data['description'],
                    mb_strlen($place)<=255?$place:$data['adresse']);
                $work->setPriorite((int)$category['priorite_defaut']);
                $details=array_intersect_key($data,array_flip(ClientForm::STEPS[3]))+['files'=>$files];
                $this->em->persist($work);
                $this->em->persist(new ClientDemande($work,$nonce,json_encode($details,JSON_THROW_ON_ERROR)));
                $this->em->flush();
                return $work->getId();
            });
        } catch (\Throwable $e) {
            $this->images->remove($copied,false);
            throw $e;
        }
    }
}
