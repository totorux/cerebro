<?php

namespace App\Entity;

use App\Repository\ServeurStatutRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ServeurStatutRepository::class)]
class ServeurStatut
{
    /**
     * Sections du menu latéral qui peuvent être affichées ou masquées
     * depuis la page "Statut de Cerebro" (clé => [libellé, icône]).
     * "Gestions global" n'en fait pas partie : elle reste toujours visible
     * pour ne jamais perdre l'accès à cette page.
     */
    public const MENUS = [
        'tokens'       => ['Tokens', 'fa-key'],
        'imprimantes'  => ['Imprimantes', 'fa-print'],
        'partages'     => ['Partages', 'fa-folder-open'],
        'vpn'          => ['VPN', 'fa-shield-halved'],
        'certificats'  => ['Certificats', 'fa-certificate'],
        'bureau'       => ['Bureau', 'fa-palette'],
        'applications' => ['Applications', 'fa-table-cells-large'],
        'tse'          => ['Accès TSE', 'fa-display'],
        'debs'         => ['Dépôts et paquets', 'fa-box-open'],
    ];

    /**
     * Menus masqués tant qu'aucun choix n'a été enregistré
     * (correspond à l'état historique du menu).
     */
    public const MENUS_MASQUES_DEFAUT = ['tokens', 'bureau'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'integer')]
    private $Statuts;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private $Openvpn;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private $Proxy;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private $WGGSM;

    #[ORM\Column(type: 'boolean', nullable: true)]
    private $WGPC;

    /**
     * Clés des menus masqués, séparées par des virgules.
     * NULL = jamais configuré (valeurs par défaut), "" = tout est affiché.
     */
    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    private $MenusMasques;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getStatuts(): ?int
    {
        return $this->Statuts;
    }

    public function setStatuts(int $Statuts): self
    {
        $this->Statuts = $Statuts;

        return $this;
    }

    public function getOpenvpn(): ?bool
    {
        return $this->Openvpn;
    }

    public function setOpenvpn(?bool $Openvpn): self
    {
        $this->Openvpn = $Openvpn;

        return $this;
    }

    public function getProxy(): ?bool
    {
        return $this->Proxy;
    }

    public function setProxy(?bool $Proxy): self
    {
        $this->Proxy = $Proxy;

        return $this;
    }

    public function getWGGSM(): ?bool
    {
        return $this->WGGSM;
    }

    public function setWGGSM(?bool $WGGSM): self
    {
        $this->WGGSM = $WGGSM;

        return $this;
    }

    public function getWGPC(): ?bool
    {
        return $this->WGPC;
    }

    public function setWGPC(?bool $WGPC): self
    {
        $this->WGPC = $WGPC;

        return $this;
    }

    /**
     * @return string[] clés des menus masqués
     */
    public function getMenusMasques(): array
    {
        if ($this->MenusMasques === null) {
            return self::MENUS_MASQUES_DEFAUT;
        }

        return array_values(array_intersect(
            array_keys(self::MENUS),
            explode(',', $this->MenusMasques)
        ));
    }

    /**
     * @param string[] $menus clés des menus à masquer
     */
    public function setMenusMasques(array $menus): self
    {
        $this->MenusMasques = implode(',', array_intersect(array_keys(self::MENUS), $menus));

        return $this;
    }

    /**
     * Utilisé par le formulaire : liste des menus affichés.
     *
     * @return string[]
     */
    public function getMenusVisibles(): array
    {
        return array_values(array_diff(array_keys(self::MENUS), $this->getMenusMasques()));
    }

    /**
     * @param string[]|null $menus
     */
    public function setMenusVisibles(?array $menus): self
    {
        return $this->setMenusMasques(array_diff(array_keys(self::MENUS), $menus ?: []));
    }
}
