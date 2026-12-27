<?php

namespace App\Enum;

enum ModePaiement: string
{
    case Carte = 'Carte fictive';
    case SurPlace = 'Paiement sur place simulé';
}
