<?php

namespace App\Controller;

use App\Repository\TacheRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('IS_AUTHENTICATED_REMEMBERED')]
class TacheListeController extends AbstractController
{
    #[Route('/taches/affectees', name: 'app_taches_affectees')]
    public function affectees(TacheRepository $repo): Response
    {
        return $this->render('acceuille/liste_taches.html.twig', [
            'titre' => 'Affectées à moi',
            'taches' => $repo->findAffecteesA($this->getUser()),
        ]);
    }

    #[Route('/taches/echeances', name: 'app_taches_echeances')]
    public function echeances(TacheRepository $repo): Response
    {
        $user = $this->isGranted('ROLE_ADMIN') ? null : $this->getUser();

        return $this->render('acceuille/liste_taches.html.twig', [
            'titre' => 'Échéances proches',
            'taches' => $repo->findEcheancesProches(new \DateTime('+7 days'), $user),
        ]);
    }
}