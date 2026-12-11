<?php

namespace App\Controller;

use App\Entity\Utilisateur;
use App\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/profil')]
class ProfilController extends AbstractController
{
    // Clé de session où le LoginController mémorise l'id de l'utilisateur connecté
    private const SESSION_CLE = 'utilisateur_id';

    // Photo de profil : dossier (dans public/), taille maximale et formats acceptés
    private const PHOTO_DOSSIER = 'uploads/profils';
    private const PHOTO_TAILLE_MAX = 2 * 1024 * 1024; // 2 Mo
    private const PHOTO_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    #[Route('/', name: 'app_profil', methods: ['GET'])]
    public function index(Request $request, UtilisateurRepository $repo): Response
    {
        $utilisateur = $this->utilisateurConnecte($request, $repo);
        if (!$utilisateur) {
            return $this->redirectToRoute('app_login');
        }

        return $this->render('profil/index.html.twig', [
            'utilisateur' => $utilisateur,
        ]);
    }

    #[Route('/informations', name: 'app_profil_infos', methods: ['POST'])]
    public function modifierInfos(
        Request $request,
        UtilisateurRepository $repo,
        EntityManagerInterface $em
    ): Response {
        $utilisateur = $this->utilisateurConnecte($request, $repo);
        if (!$utilisateur) {
            return $this->redirectToRoute('app_login');
        }

        if (!$this->isCsrfTokenValid('profil_infos', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Le formulaire a expiré, veuillez réessayer.');

            return $this->redirectToRoute('app_profil');
        }

        $prenom = trim((string) $request->request->get('prenom'));
        $nom = trim((string) $request->request->get('nom'));
        $email = trim((string) $request->request->get('email'));

        $erreur = null;
        if ($prenom === '' || $nom === '') {
            $erreur = 'Le prénom et le nom sont obligatoires.';
        } elseif (mb_strlen($prenom) > 100 || mb_strlen($nom) > 100) {
            $erreur = 'Le prénom et le nom ne peuvent pas dépasser 100 caractères.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 180) {
            $erreur = "L'adresse e-mail n'est pas valide.";
        } else {
            $autre = $repo->findOneBy(['email' => $email]);
            if ($autre && $autre->getId() !== $utilisateur->getId()) {
                $erreur = 'Cette adresse e-mail est déjà utilisée par un autre compte.';
            }
        }

        if ($erreur) {
            $this->addFlash('error', $erreur);
        } else {
            $utilisateur->setPrenom($prenom)->setNom($nom)->setEmail($email);
            $em->flush();
            $this->addFlash('success', 'Vos informations ont été mises à jour.');
        }

        return $this->redirectToRoute('app_profil');
    }

    #[Route('/mot-de-passe', name: 'app_profil_mdp', methods: ['POST'])]
    public function changerMotDePasse(
        Request $request,
        UtilisateurRepository $repo,
        EntityManagerInterface $em
    ): Response {
        $utilisateur = $this->utilisateurConnecte($request, $repo);
        if (!$utilisateur) {
            return $this->redirectToRoute('app_login');
        }

        if (!$this->isCsrfTokenValid('profil_mdp', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Le formulaire a expiré, veuillez réessayer.');

            return $this->redirectToRoute('app_profil');
        }

        $actuel = (string) $request->request->get('mot_de_passe_actuel');
        $nouveau = (string) $request->request->get('nouveau_mot_de_passe');
        $confirmation = (string) $request->request->get('confirmation');

        // Utiliser la même méthode de hachage que dans l'inscription et la connexion
        if (!password_verify($actuel, (string) $utilisateur->getMotDePasse())) {
            $erreur = 'Le mot de passe actuel est incorrect.';
        } elseif (strlen($nouveau) < 8) {
            $erreur = 'Le nouveau mot de passe doit contenir au moins 8 caractères.';
        } elseif ($nouveau !== $confirmation) {
            $erreur = 'Le nouveau mot de passe et sa confirmation ne sont pas identiques.';
        } elseif ($nouveau === $actuel) {
            $erreur = "Le nouveau mot de passe doit être différent de l'ancien.";
        } else {
            $erreur = null;
        }

        if ($erreur) {
            $this->addFlash('error', $erreur);
        } else {
            $utilisateur->setMotDePasse(password_hash($nouveau, PASSWORD_DEFAULT));
            // Invalide un éventuel lien "mot de passe oublié" encore en attente
            $utilisateur->setResetToken(null);
            $utilisateur->setResetTokenExpiresAt(null);
            $em->flush();

            // Nouvel identifiant de session après un changement de mot de passe
            $request->getSession()->migrate(true);

            $this->addFlash('success', 'Votre mot de passe a été modifié.');
        }

        return $this->redirectToRoute('app_profil');
    }

    #[Route('/photo', name: 'app_profil_photo', methods: ['POST'])]
    public function changerPhoto(
        Request $request,
        UtilisateurRepository $repo,
        EntityManagerInterface $em
    ): Response {
        $utilisateur = $this->utilisateurConnecte($request, $repo);
        if (!$utilisateur) {
            return $this->redirectToRoute('app_login');
        }

        if (!$this->isCsrfTokenValid('profil_photo', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Le formulaire a expiré, veuillez réessayer.');

            return $this->redirectToRoute('app_profil');
        }

        $fichier = $request->files->get('photo');
        $extension = null;
        $erreur = null;

        if (!$fichier instanceof UploadedFile) {
            $erreur = 'Veuillez choisir une image.';
        } elseif (!$fichier->isValid()) {
            $erreur = "Le fichier n'a pas pu être envoyé (taille maximale : 2 Mo).";
        } elseif ($fichier->getSize() > self::PHOTO_TAILLE_MAX) {
            $erreur = "L'image est trop lourde (2 Mo maximum).";
        } else {
            // On se fie au contenu réel du fichier, pas à son nom ni au type annoncé par le navigateur
            $extension = self::PHOTO_TYPES[$fichier->getMimeType() ?? ''] ?? null;
            if ($extension === null || @getimagesize($fichier->getPathname()) === false) {
                $erreur = 'Format non accepté : utilisez une image JPG, PNG ou WebP.';
            }
        }

        if (!$erreur) {
            $dossier = $this->getParameter('kernel.project_dir') . '/public/' . self::PHOTO_DOSSIER;
            if (!is_dir($dossier) && !mkdir($dossier, 0775, true) && !is_dir($dossier)) {
                $erreur = "Le dossier des photos n'a pas pu être créé.";
            } else {
                $nom = bin2hex(random_bytes(16)) . '.' . $extension;
                try {
                    $fichier->move($dossier, $nom);
                } catch (FileException) {
                    $erreur = "La photo n'a pas pu être enregistrée (droits d'écriture sur le dossier ?).";
                }
            }
        }

        if ($erreur) {
            $this->addFlash('error', $erreur);
        } else {
            $this->supprimerFichierPhoto($utilisateur->getPhoto());
            $utilisateur->setPhoto($nom);
            $em->flush();
            $this->addFlash('success', 'Votre photo de profil a été mise à jour.');
        }

        return $this->redirectToRoute('app_profil');
    }

    #[Route('/photo/supprimer', name: 'app_profil_photo_supprimer', methods: ['POST'])]
    public function supprimerPhoto(
        Request $request,
        UtilisateurRepository $repo,
        EntityManagerInterface $em
    ): Response {
        $utilisateur = $this->utilisateurConnecte($request, $repo);
        if (!$utilisateur) {
            return $this->redirectToRoute('app_login');
        }

        if (!$this->isCsrfTokenValid('profil_photo_supprimer', (string) $request->request->get('_token'))) {
            $this->addFlash('error', 'Le formulaire a expiré, veuillez réessayer.');

            return $this->redirectToRoute('app_profil');
        }

        $this->supprimerFichierPhoto($utilisateur->getPhoto());
        $utilisateur->setPhoto(null);
        $em->flush();
        $this->addFlash('success', 'Votre photo de profil a été supprimée.');

        return $this->redirectToRoute('app_profil');
    }

    #[Route('/deconnexion', name: 'app_profil_deconnexion', methods: ['POST'])]
    public function deconnexion(Request $request): Response
    {
        if ($this->isCsrfTokenValid('profil_deconnexion', (string) $request->request->get('_token'))) {
            $request->getSession()->invalidate();
        }

        return $this->redirectToRoute('app_login');
    }

    /** Supprime le fichier d'une ancienne photo (basename : aucun chemin extérieur au dossier n'est possible). */
    private function supprimerFichierPhoto(?string $photo): void
    {
        if (!$photo) {
            return;
        }

        $chemin = $this->getParameter('kernel.project_dir') . '/public/' . self::PHOTO_DOSSIER . '/' . basename($photo);
        if (is_file($chemin)) {
            @unlink($chemin);
        }
    }

    /**
     * Retrouve l'utilisateur connecté :
     * 1) via Symfony Security si elle est utilisée, 2) sinon via l'id mémorisé en session à la connexion.
     */
    private function utilisateurConnecte(Request $request, UtilisateurRepository $repo): ?Utilisateur
    {
        $user = $this->getUser();
        if ($user instanceof Utilisateur) {
            return $user;
        }

        $id = $request->getSession()->get(self::SESSION_CLE);

        return $id ? $repo->find($id) : null;
    }
}