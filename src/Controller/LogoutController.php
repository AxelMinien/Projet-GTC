<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;

class LogoutController extends AbstractController
{
    #[Route('/logout', name: 'app_logout')]
    public function logout(): void
    {
        // Jamais exécuté : le firewall intercepte /logout, déconnecte et supprime le cookie REMEMBERME
        throw new \LogicException('Cette méthode est interceptée par la clé logout du firewall.');
    }
}
