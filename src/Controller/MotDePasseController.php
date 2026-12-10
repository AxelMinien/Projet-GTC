<?php

namespace App\Controller;

use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class MotDePasseController extends AbstractController
{
    // Durée de validité du lien (en minutes) et attente avant de pouvoir redemander un mail (en secondes)
    private const VALIDITE_MINUTES = 15;
    private const ATTENTE_SECONDES = 60;

    #[Route('/mot-de-passe-oublie', name: 'app_mot_de_passe_oublie')]
    public function demande(
        Request $request,
        UtilisateurRepository $repo,
        EntityManagerInterface $em,
        MailerInterface $mailer
    ): Response {
        $session = $request->getSession();
        $message = null;
        $erreur = null;
        $email = '';

        // Secondes restantes avant de pouvoir redemander un e-mail (mémorisé dans la session du navigateur)
        $dernierEnvoi = (int) $session->get('reset_dernier_envoi', 0);
        $attente = max(0, self::ATTENTE_SECONDES - (time() - $dernierEnvoi));

        if ($request->isMethod('POST')) {
            $email = trim((string) $request->request->get('email'));

            if ($attente > 0) {
                $erreur = "Veuillez patienter encore $attente seconde(s) avant de demander un nouvel e-mail.";
            } else {
                $utilisateur = $repo->findOneBy(['email' => $email]);

                // Protection par compte : pas de nouveau mail si le dernier date de moins d'une minute.
                // Le dernier lien a été créé il y a moins d'une minute si son expiration tombe entre
                // (maintenant + 14 min) et (maintenant + 15 min). La borne haute évite de confondre
                // un ancien lien (créé avec une autre durée) avec un lien récent.
                $maintenant = new \DateTimeImmutable();
                $limiteBasse = $maintenant->modify('+' . (self::VALIDITE_MINUTES * 60 - self::ATTENTE_SECONDES) . ' seconds');
                $limiteHaute = $maintenant->modify('+' . (self::VALIDITE_MINUTES * 60) . ' seconds');
                $expiration = $utilisateur?->getResetTokenExpiresAt();
                $recent = $expiration !== null && $expiration > $limiteBasse && $expiration <= $limiteHaute;

                if ($utilisateur && !$recent) {
                    // Le token en clair part dans l'e-mail, seul son hash est stocké en base
                    $token = bin2hex(random_bytes(32));
                    $utilisateur->setResetToken(hash('sha256', $token));
                    $utilisateur->setResetTokenExpiresAt(new \DateTimeImmutable('+' . self::VALIDITE_MINUTES . ' minutes'));
                    $em->flush();

                    $lien = $this->generateUrl(
                        'app_reinitialisation',
                        ['token' => $token],
                        UrlGeneratorInterface::ABSOLUTE_URL
                    );

                    $duree = self::VALIDITE_MINUTES;
                    $prenom = htmlspecialchars((string) $utilisateur->getPrenom());
                    $mail = (new Email())
                        ->from('taskmanager.projet@gmail.com') // ton adresse Gmail du projet
                        ->to($utilisateur->getEmail())
                        ->subject('Réinitialisation de votre mot de passe')
                        ->text("Bonjour,\n\nPour choisir un nouveau mot de passe, ouvrez ce lien (valable $duree minutes) :\n$lien\n\nSi vous n'êtes pas à l'origine de cette demande, ignorez ce message.")
                        ->html("<p>Bonjour $prenom,</p>"
                            . "<p>Pour choisir un nouveau mot de passe, cliquez ici : <a href=\"$lien\">Réinitialiser mon mot de passe</a></p>"
                            . "<p>Ce lien est valable $duree minutes. Si vous n'êtes pas à l'origine de cette demande, ignorez ce message.</p>");

                    try {
                        $mailer->send($mail);
                    } catch (TransportExceptionInterface) {
                        $erreur = "L'e-mail n'a pas pu être envoyé. Réessayez plus tard.";
                    }
                }

                // Même message que l'adresse existe ou non (on ne révèle pas quels comptes existent)
                if (!$erreur) {
                    $message = "Si un compte existe avec cette adresse, un e-mail vient d'être envoyé. Le lien est valable " . self::VALIDITE_MINUTES . ' minutes.';
                    $session->set('reset_dernier_envoi', time());
                    $attente = self::ATTENTE_SECONDES;
                }
            }
        }

        return $this->render('mot_de_passe/oublie.html.twig', [
            'message' => $message,
            'erreur' => $erreur,
            'email' => $email,
            'attente' => $attente,
        ]);
    }

    #[Route('/reinitialiser-mot-de-passe/{token}', name: 'app_reinitialisation')]
    public function reinitialiser(
        string $token,
        Request $request,
        UtilisateurRepository $repo,
        EntityManagerInterface $em
    ): Response {
        $utilisateur = $repo->findOneBy(['resetToken' => hash('sha256', $token)]);
        $valide = $utilisateur !== null
            && $utilisateur->getResetTokenExpiresAt() !== null
            && $utilisateur->getResetTokenExpiresAt() > new \DateTimeImmutable();
        $erreur = null;

        if ($valide && $request->isMethod('POST')) {
            $password = (string) $request->request->get('password');
            $confirm = (string) $request->request->get('password_confirm');

            if (strlen($password) < 8) {
                $erreur = 'Le mot de passe doit contenir au moins 8 caractères.';
            } elseif ($password !== $confirm) {
                $erreur = 'Les deux mots de passe ne sont pas identiques.';
            } else {
                // Utiliser la même méthode de hachage que dans l'inscription
                $utilisateur->setMotDePasse(password_hash($password, PASSWORD_DEFAULT));
                $utilisateur->setResetToken(null);
                $utilisateur->setResetTokenExpiresAt(null);
                $em->flush();

                $this->addFlash('success', 'Mot de passe modifié. Vous pouvez vous connecter.');

                return $this->redirectToRoute('app_login');
            }
        }

        return $this->render('mot_de_passe/reinitialisation.html.twig', [
            'valide' => $valide,
            'erreur' => $erreur,
        ]);
    }
}