<?php

namespace App\Form;

use App\Entity\Utilisateurs;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Attribution directe d'un partage, d'une application ou d'un serveur TSE à des utilisateurs (liste à double colonne).
 * Le formulaire ne porte que la liste : l'enregistrement passe par App\Service\AttributionUtilisateurs.
 * EN: direct assignment of a share, application or TSE server to users (dual list). Saved by AttributionUtilisateurs.
 */
class AttributionUtilisateursType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('utilisateurs', EntityType::class, [
            'class' => Utilisateurs::class,
            'query_builder' => fn (EntityRepository $r) => $r->createQueryBuilder('u')
                ->leftJoin('u.Service', 's')->addSelect('s')
                ->orderBy('u.Login', 'ASC'),
            // Services de l'utilisateur affichés pour choisir plus facilement / user services shown to help choosing
            'choice_label' => function (Utilisateurs $u) {
                $services = array_map(fn ($s) => $s->getNom(), $u->getService()->toArray());

                return $u->getLogin() . ' - ' . $u->getNom() . ($services ? ' · ' . implode(', ', $services) : '');
            },
            'multiple' => true,
            'required' => false,
            'label' => false,
            'attr' => ['class' => 'duallistbox'],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => null]);
    }
}
