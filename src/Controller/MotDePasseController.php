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
    #[Route('/mot-de-passe-oublie', name: 'app_mot_de_passe_oublie')]
    public function demande(
        Request $request,
        UtilisateurRepository $repo,
        EntityManagerInterface $em,
        MailerInterface $mailer
    ): Response {
        $message = null;
        $erreur = null;
        $email = '';

        if ($request->isMethod('POST')) {
            $email = trim((string) $request->request->get('email'));
            $utilisateur = $repo->findOneBy(['email' => $email]);

            if ($utilisateur) {
                $maintenant = new \DateTimeImmutable();
                $expirationActuelle = $utilisateur->getResetTokenExpiresAt();

                // Le token dure 15 min : s'il expire dans plus de 10 min, il a été envoyé il y a moins de 5 min
                if ($expirationActuelle !== null && $expirationActuelle > $maintenant->modify('+10 minutes')) {
                    $erreur = 'Un e-mail a déjà été envoyé récemment. Veuillez patienter 5 minutes avant de réessayer.';
                } else {
                    // Le token en clair part dans l'e-mail, seul son hash est stocké en base
                    $token = bin2hex(random_bytes(32));
                    $utilisateur->setResetToken(hash('sha256', $token));
                    $utilisateur->setResetTokenExpiresAt($maintenant->modify('+15 minutes'));
                    $em->flush();

                    $lien = $this->generateUrl(
                        'app_reinitialisation',
                        ['token' => $token],
                        UrlGeneratorInterface::ABSOLUTE_URL
                    );

                    $prenom = htmlspecialchars((string) $utilisateur->getPrenom());
                    $mail = (new Email())
                        ->from('taskmanager.projet@gmail.com') // ton adresse Gmail du projet
                        ->to($utilisateur->getEmail())
                        ->subject('Réinitialisation de votre mot de passe')
                        ->text("Bonjour,\n\nPour choisir un nouveau mot de passe, ouvrez ce lien (valable 15 minutes) :\n$lien\n\nSi vous n'êtes pas à l'origine de cette demande, ignorez ce message.")
                        ->html("<p>Bonjour $prenom,</p>"
                            . "<p>Pour choisir un nouveau mot de passe, cliquez ici : <a href=\"$lien\">Réinitialiser mon mot de passe</a></p>"
                            . "<p>Ce lien est valable 15 minutes. Si vous n'êtes pas à l'origine de cette demande, ignorez ce message.</p>");

                    try {
                        $mailer->send($mail);
                    } catch (TransportExceptionInterface) {
                        $erreur = "L'e-mail n'a pas pu être envoyé. Réessayez plus tard.";
                    }
                }
            }

            // Même message que l'adresse existe ou non (on ne révèle pas quels comptes existent)
            if (!$erreur) {
                $message = "Si un compte existe avec cette adresse, un e-mail vient d'être envoyé.";
            }
        }

        return $this->render('mot_de_passe/oublie.html.twig', [
            'message' => $message,
            'erreur' => $erreur,
            'email' => $email,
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
