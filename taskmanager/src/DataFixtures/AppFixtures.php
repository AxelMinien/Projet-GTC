<?php

namespace App\DataFixtures;

use App\Entity\JournalActivite;
use App\Entity\Projet;
use App\Entity\Tache;
use App\Entity\Utilisateur;
use App\Enum\Priorite;
use App\Enum\Statut;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AppFixtures extends Fixture
{
    public function __construct(private UserPasswordHasherInterface $hasher) {}

    public function load(ObjectManager $manager): void
    {
        $faker = \Faker\Factory::create('fr_FR');

        $creer = function (string $prenom, string $nom, string $email, string $role) use ($manager): Utilisateur {
            $u = (new Utilisateur())->setPrenom($prenom)->setNom($nom)->setEmail($email)->setRole($role);
            $u->setMotDePasse($this->hasher->hashPassword($u, 'password'));
            $manager->persist($u);
            return $u;
        };

        $admin = $creer('Admin', 'Test', 'admin@test.com', 'ROLE_ADMIN');
        $users = [$admin];
        for ($i = 0; $i < 8; $i++) {
            $users[] = $creer($faker->firstName(), $faker->lastName(), $faker->unique()->safeEmail(), 'ROLE_USER');
        }

        for ($p = 0; $p < 4; $p++) {
            $projet = (new Projet())
                ->setNom(ucfirst($faker->words(2, true)))
                ->setDescription($faker->paragraph())
                ->setCreateur($faker->randomElement($users));

            // Utilisateurs membres du projet (réutilisés pour affecter les tâches)
            $membresChoisis = $faker->randomElements($users, $faker->numberBetween(2, 4));
            foreach ($membresChoisis as $membre) {
                $projet->ajouterMembre($membre);
            }
            $manager->persist($projet);

            for ($t = 0; $t < 6; $t++) {
                $tache = (new Tache())
                    ->setTitre(ucfirst($faker->sentence(4)))
                    ->setDescription($faker->paragraph())
                    ->setStatut($faker->randomElement(Statut::cases()))
                    ->setPriorite($faker->randomElement(Priorite::cases()))
                    ->setDateEcheance(\DateTimeImmutable::createFromMutable($faker->dateTimeBetween('-10 days', '+30 days')))
                    ->setProjet($projet)
                    ->setAffecteA($faker->randomElement($membresChoisis));
                $manager->persist($tache);

                $manager->persist((new JournalActivite())
                    ->setTache($tache)
                    ->setUtilisateur($projet->getCreateur())
                    ->setChampModifie('création')
                    ->setNouvelleValeur($tache->getTitre()));
            }
        }

        $manager->flush();
    }
}