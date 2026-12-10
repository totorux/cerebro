<?php

namespace App\Entity;

use App\Repository\DesktopConfRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DesktopConfRepository::class)]
class DesktopConf
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private $id;

    #[ORM\Column(type: 'string', length: 255)]
    private $Name;

    // Anciens champs sans colonne en base (plus mappés) : conservés vides pour les templates qui les affichent
    private ?string $Syspath = null;
    private ?string $Filefield = null;
    private ?string $Fieldvalue = null;

    #[ORM\ManyToMany(targetEntity: Services::class, inversedBy: 'desktopConfs')]
    private $Groupe;

    #[ORM\ManyToMany(targetEntity: UtilisateursDesktop::class, mappedBy: 'DesktopConf')]
    private $utilisateursDesktops;

    #[ORM\ManyToOne(targetEntity: OS::class, inversedBy: 'desktopConfs')]
    private $Os;

    #[ORM\Column(type: 'string', length: 255)]
    private $Script;

    public function __construct()
    {
        $this->Groupe = new ArrayCollection();
        $this->utilisateursDesktops = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): ?string
    {
        return $this->Name;
    }

    public function setName(string $Name): self
    {
        $this->Name = $Name;

        return $this;
    }

    public function getSyspath(): ?string
    {
        return $this->Syspath;
    }

    public function setSyspath(string $Syspath): self
    {
        $this->Syspath = $Syspath;

        return $this;
    }

    public function getFilefield(): ?string
    {
        return $this->Filefield;
    }

    public function setFilefield(string $Filefield): self
    {
        $this->Filefield = $Filefield;

        return $this;
    }

    public function getFieldvalue(): ?string
    {
        return $this->Fieldvalue;
    }

    public function setFieldvalue(string $Fieldvalue): self
    {
        $this->Fieldvalue = $Fieldvalue;

        return $this;
    }

    /**
     * @return Collection<int, Services>
     */
    public function getGroupe(): Collection
    {
        return $this->Groupe;
    }

    public function addGroupe(Services $groupe): self
    {
        if (!$this->Groupe->contains($groupe)) {
            $this->Groupe[] = $groupe;
        }

        return $this;
    }

    public function removeGroupe(Services $groupe): self
    {
        $this->Groupe->removeElement($groupe);

        return $this;
    }

    public function __toString() {
      return (string) $this->getId();
    }

    /**
     * @return Collection<int, UtilisateursDesktop>
     */
    public function getUtilisateursDesktops(): Collection
    {
        return $this->utilisateursDesktops;
    }

    public function addUtilisateursDesktop(UtilisateursDesktop $utilisateursDesktop): self
    {
        if (!$this->utilisateursDesktops->contains($utilisateursDesktop)) {
            $this->utilisateursDesktops[] = $utilisateursDesktop;
            $utilisateursDesktop->addDesktopConf($this);
        }

        return $this;
    }

    public function removeUtilisateursDesktop(UtilisateursDesktop $utilisateursDesktop): self
    {
        if ($this->utilisateursDesktops->removeElement($utilisateursDesktop)) {
            $utilisateursDesktop->removeDesktopConf($this);
        }

        return $this;
    }

    public function getOs(): ?OS
    {
        return $this->Os;
    }

    public function setOs(?OS $Os): self
    {
        $this->Os = $Os;

        return $this;
    }

    public function getScript(): ?string
    {
        return $this->Script;
    }

    public function setScript(string $Script): self
    {
        $this->Script = $Script;

        return $this;
    }

}
