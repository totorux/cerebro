<?php

namespace App\Entity;

use App\Repository\ContactHoraireRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Nombre de contacts des postes (appels /visu/imp/... et /visu/default/...) par heure.
 * Une ligne par jour et par heure, incrémentée par ContactHoraireRepository::compter().
 */
#[ORM\Entity(repositoryClass: ContactHoraireRepository::class)]
#[ORM\Table(name: 'contact_horaire')]
class ContactHoraire
{
    #[ORM\Id]
    #[ORM\Column(type: 'date_immutable')]
    private \DateTimeImmutable $jour;

    /** Heure de 0 à 23 (fuseau Europe/Paris) */
    #[ORM\Id]
    #[ORM\Column(type: 'smallint')]
    private int $heure;

    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $nb = 0;

    public function getJour(): \DateTimeImmutable
    {
        return $this->jour;
    }

    public function getHeure(): int
    {
        return $this->heure;
    }

    public function getNb(): int
    {
        return $this->nb;
    }
}
