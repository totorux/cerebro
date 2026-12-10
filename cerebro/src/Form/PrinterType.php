<?php

namespace App\Form;

use App\Entity\Printer;
use App\Entity\ImprimantesModeles;
use App\Entity\OfficePlace;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Doctrine\ORM\EntityRepository;
use Symfony\Contracts\Translation\TranslatorInterface;

class PrinterType extends AbstractType
{
    public function __construct(private readonly TranslatorInterface $traducteur)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('InventoryNumber', TextType::class, [
              'label' => 'Numéro d\'inventaire',
              'trim' => true
            ])
            ->add('Name', TextType::class, [
              'label' => 'Lieu de l\'imprimante tel qu\'il sera affiché chez l\'utilisateur, nommé comme suit : LIEU',
              'trim' => true
            ])
            ->add('IpAddress', TextType::class, ['label' => 'Adresse IP de l\'imprimante'])
            ->add('Office', EntityType::class, [
              'class' => OfficePlace::class,
              'query_builder' => function (EntityRepository $OfficePlace) {
                return $OfficePlace->createQueryBuilder('u')
                ->orderBy('u.Name', 'ASC');
              },
              'choice_label' => 'Name',
              'label' => 'Emplacement physique de l\'imprimante',
              'attr'  => ['class' => 'select2']
            ])
            ->add('Model', EntityType::class, [
              'class' => ImprimantesModeles::class,
              'query_builder' => function (EntityRepository $ImprimantesModeles) {
                return $ImprimantesModeles->createQueryBuilder('u')
                // Configurations chargées avec les modèles, dans l'ordre de création / configurations loaded with the models
                ->leftJoin('u.imprimantesPilotes', 'p')->addSelect('p')
                ->orderBy('u.Ref', 'ASC')->addOrderBy('p.id', 'ASC');
              },
              // Configurations disponibles entre parenthèses / available configurations in brackets
              'choice_label' => function(ImprimantesModeles $ImprimantesModeles) {
                 $configurations = array_map(fn ($c) => $c->getNom(), $ImprimantesModeles->getImprimantesPilotes()->toArray());

                 return $ImprimantesModeles->getRef() . ' - OS : ' . ($ImprimantesModeles->getOs()?->getSystem() ?? '-')
                     . ' (' . ($configurations ? implode(', ', $configurations) : $this->sansConfiguration()) . ')';
              },
              // Modèle sans configuration signalé en orange dans la liste / model without configuration shown in orange
              'choice_attr' => fn (ImprimantesModeles $m) => $m->getImprimantesPilotes()->isEmpty()
                  ? ['data-alerte' => '(' . $this->sansConfiguration() . ')'] : [],
              'label' => 'Modèle de l\'imprimante',
              'attr'  => ['class' => 'select2']
            ])
            ->add('Published', CheckboxType::class, [
              'label' => 'Publier l\'imprimante',
              'required' => false,
              ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Printer::class,
        ]);
    }

    private function sansConfiguration(): string
    {
        return $this->traducteur->trans('aucune configuration');
    }
}
