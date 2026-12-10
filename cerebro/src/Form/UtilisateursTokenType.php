<?php

namespace App\Form;

use App\Entity\UtilisateursToken;
use App\Entity\Utilisateurs;
use App\Entity\Token;
use Symfony\Component\Form\AbstractType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Doctrine\ORM\EntityRepository;

class UtilisateursTokenType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('Utilisateur', EntityType::class, [
              'class' => Utilisateurs::class,
              'query_builder' => function (EntityRepository $Utilisateurs) {
                return $Utilisateurs->createQueryBuilder('u')
                ->LeftJoin('u.utilisateursToken','utilpart')
                ->Where('utilpart.Utilisateur IS null')
                ->orderBy('u.Login', 'ASC');
              },
              'choice_label' => function(Utilisateurs $Utilisateurs) {
                return $Utilisateurs->getLogin() . ' - ' . $Utilisateurs->getNom();
              },
              'label' => 'Utilisateur :'
            ])
            ->add('Token', EntityType::class, [
              'class' => Token::class,
              'query_builder' => function (EntityRepository $Token) {
                return $Token->createQueryBuilder('u')
                ->LeftJoin('u.utilisateursTokens','attu')
                ->Where('u.lost = 0 AND attu.Utilisateur IS null')
                ->orderBy('u.numSerie', 'ASC');
              },
              'choice_label' => function(Token $Token) {
                return $Token->getnumSerie();
              },
              'label' => 'Liste des tokens :',
              'multiple' => true,
              'expanded' => false,
              'attr'  => ['class' => 'duallistbox'],
              'required' => false
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => UtilisateursToken::class,
        ]);
    }
}
