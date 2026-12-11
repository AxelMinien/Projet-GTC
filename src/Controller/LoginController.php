<?php
namespace App\Controller;

use App\Repository\UtilisateurRepository;
use App\Security\LoginAuthenticator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;

class LoginController extends AbstractController
{
    #[Route('/login', name: 'app_login')]
    public function index(
        Request $request,
        UtilisateurRepository $repo,
        EntityManagerInterface $em,
        Security $security
    ): Response {
        // Déjà connecté (session ou cookie "se souvenir de moi")
        if ($this->isGranted('IS_AUTHENTICATED_FULLY')) {
            return $this->redirectToRoute('app_acceuille');
        }

        $utilisateur = null;
        $erreur = null;
        $email = null;

        if ($request->isMethod('POST')) {
            $email = trim((string) $request->request->get('email'));
            $motDePasse = (string) $request->request->get('password');

            if (!$this->isCsrfTokenValid('authenticate', (string) $request->request->get('_csrf_token'))) {
                $erreur = 'Jeton de sécurité invalide, veuillez réessayer.';
            } else {
                $user = $repo->findOneBy(['email' => $email]);

                if (!$user) {
                    $erreur = "Cet utilisateur n'existe pas.";
                } else {
                    $stocke = (string) $user->getPassword();
                    $motDePasseValide = false;

                    if (password_get_info($stocke)['algo'] === null) {
                        // Ancien mot de passe en clair : on le vérifie puis on le hache
                        if ($stocke !== '' && hash_equals($stocke, $motDePasse)) {
                            $user->setMotDePasse(password_hash($motDePasse, PASSWORD_DEFAULT));
                            $em->flush();
                            $motDePasseValide = true;
                        }
                    } elseif (password_verify($motDePasse, $stocke)) {
                        $motDePasseValide = true;
                    }

                    if ($motDePasseValide) {
                        // "Se souvenir de moi" : badge activé seulement si la case est cochée
                        $badges = [];
                        if ($request->request->getBoolean('_remember_me')) {
                            $rememberMe = new RememberMeBadge();
                            $rememberMe->enable();
                            $badges[] = $rememberMe;
                        }

                        $security->login($user, LoginAuthenticator::class, 'main', $badges);
                        return $this->redirectToRoute('app_acceuille');
                    }

                    $erreur = "Mot de passe incorrect.";
                }
            }
        }

        return $this->render('login/index.html.twig', [
            'utilisateur' => $utilisateur,
            'erreur' => $erreur,
            'email' => $email,
        ]);
    }
}