<?php
declare(strict_types=1);
namespace App\Controller;

use App\Entity\User;
use App\Service\{InvitationSender, Profiles};
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request,Response};
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

final class InvitationController extends AbstractController
{
    public function __construct(private Connection $db, private InvitationSender $sender) {}

    #[Route('/admin/invitations', name:'invitations', methods:['GET','POST'])]
    public function manage(Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('invite', $request->request->get('_token'))) throw $this->createAccessDeniedException();
            $email = strtolower(trim($request->request->getString('email')));
            $role = $request->request->getString('role');
            $department = $role === 'technicien' ? 'IT' : trim($request->request->getString('department'));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email)>180 ||
                !in_array($role,['client','technicien'],true) || !preg_match("~^[\\p{L}\\p{N}][\\p{L}\\p{M}\\p{N} '&.,()/–-]{0,79}$~uD",$department)) {
                $this->addFlash('error','Vérifiez l’adresse, le profil et le département du client.');
            } elseif ($this->db->fetchOne('SELECT 1 FROM app_user WHERE email=?',[$email])) {
                $this->addFlash('error','Un compte utilise déjà cette adresse.');
            } else {
                try {
                    $this->dispatchInvite($email, $role, $department);
                    $this->addFlash('ok',$this->sender->preview() ? 'Aperçu enregistré dans var/mail-preview. Aucun e-mail envoyé.' : 'Invitation transmise au serveur SMTP.');
                } catch (\Throwable $e) {
                    $this->addFlash('error','Invitation non confirmée. Vérifiez DEFAULT_URI, le transport SMTP et les identifiants, puis réessayez.');
                }
            }
            return $this->redirectToRoute('invitations');
        }
        $rows = $this->db->fetchAllAssociative('SELECT id,email,profile_role,department,expires_at,state,delivery FROM account_invitation ORDER BY issued_at DESC,id DESC LIMIT 100');
        return $this->render('invitation/admin.html.twig',[
            'rows'=>$rows, 'now'=>time(), 'preview'=>$this->sender->preview(), 'origin'=>$this->sender->origin(),
        ]);
    }

    private function dispatchInvite(string $email, string $role, string $department): void
    {
        $this->db->transactional(function (Connection $db) use ($email,$role,$department) {
            $token = bin2hex(random_bytes(32));
            $now = time();
            $fields = ['profile_role'=>$role,'department'=>$department,'token_hash'=>hash('sha256',$token),
                'issued_at'=>$now,'expires_at'=>$now+3600,'state'=>'pending',
                'invited_by'=>$this->getUser()->getId(),'delivery'=>$this->sender->preview()?'Aperçu':'SMTP'];
            $id = $db->fetchOne('SELECT id FROM account_invitation WHERE email=? FOR UPDATE',[$email]);
            if ($db->fetchOne('SELECT 1 FROM app_user WHERE email=?',[$email])) throw new \LogicException();
            if ($id) $db->update('account_invitation',$fields,['id'=>$id]);
            else $db->insert('account_invitation',['email'=>$email]+$fields);
            // A failed send rolls back the replacement of any previous link.
            $this->sender->send($email,$role,$department,$token);
        });
    }

    #[Route('/admin/invitations/{id}/annuler', name:'cancel_invite', methods:['POST'])]
    public function cancel(int $id, Request $request): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
        if (!$this->isCsrfTokenValid('cancel'.$id,$request->request->get('_token'))) throw $this->createAccessDeniedException();
        $this->db->update('account_invitation',['state'=>'cancelled','token_hash'=>null],['id'=>$id,'state'=>'pending']);
        return $this->redirectToRoute('invitations');
    }

    private function lookup(string $hash, bool $lock=false): array|false
    {
        return $this->db->fetchAssociative("SELECT * FROM account_invitation WHERE token_hash=? AND state='pending' AND expires_at>?".($lock?' FOR UPDATE':''),[$hash,time()]);
    }

    #[Route('/activation/{token}', name:'activate', methods:['GET','POST'], requirements:['token'=>'[0-9a-f]{64}'])]
    public function activate(string $token, Request $request, EntityManagerInterface $em, Profiles $profiles, UserPasswordHasherInterface $hasher): Response
    {
        $hash = hash('sha256',$token);
        $invite = $this->lookup($hash);
        $error = null;
        $first = $last = '';
        if ($invite && $request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('activate'.$hash,$request->request->get('_token'))) throw $this->createAccessDeniedException();
            $first = trim($request->request->getString('prenom'));
            $last = trim($request->request->getString('nom'));
            $password = $request->request->getString('password');
            $namePattern = "~^\\p{L}[\\p{L}\\p{M} .’'-]{0,79}$~uD";
            if (!preg_match($namePattern,$first) || !preg_match($namePattern,$last)) {
                $error = 'Indiquez votre prénom et votre nom (80 caractères maximum chacun).';
            } elseif (mb_strlen($password)<12 || strlen($password)>72 || str_contains($password, chr(0)) || trim($password)==='') {
                $error = 'Le mot de passe doit contenir au moins 12 caractères et au plus 72 octets.';
            } elseif ($password !== $request->request->getString('confirmation')) {
                $error = 'Les mots de passe ne correspondent pas.';
            } else {
                try {
                    $created = $em->wrapInTransaction(function () use ($em,$profiles,$hash,$hasher,$password,$first,$last) {
                        $row = $this->lookup($hash,true);
                        if (!$row || $row['expires_at']<=time() || !in_array($row['profile_role'],['client','technicien'],true)) return false;
                        $user = new User($row['email'],$row['profile_role']);
                        $user->completeProfile($first,$last,$row['department']);
                        $user->setPassword($hasher->hashPassword($user,$password));
                        $em->persist($user);
                        $em->flush();
                        $profiles->ensure($user);
                        $this->db->update('account_invitation',['token_hash'=>null,'state'=>'accepted'],['id'=>$row['id']]);
                        return true;
                    });
                    if ($created) {
                        $request->getSession()->getFlashBag()->add('activation','Votre compte est prêt. Connectez-vous avec votre adresse et votre mot de passe.');
                        return $this->redirectToRoute('activation_done');
                    }
                } catch (UniqueConstraintViolationException $e) {
                    // No partial account is committed.
                }
                $invite = false;
            }
        }
        $response = $this->render('invitation/form.html.twig',compact('invite','hash','error','first','last'));
        $response->headers->set('Referrer-Policy','no-referrer');
        $response->headers->set('X-Robots-Tag','noindex, nofollow');
        $response->headers->set('Cache-Control','private, no-store');
        if (!$invite) $response->setStatusCode(410);
        return $response;
    }

    #[Route('/compte/confirmation', name:'activation_done', methods:['GET'])]
    public function done(Request $request): Response
    {
        $messages = $request->getSession()->getFlashBag()->get('activation');
        if (!$messages) return $this->redirectToRoute('app_login');
        return $this->render('invitation/form.html.twig',['success'=>$messages[0]]);
    }
}
