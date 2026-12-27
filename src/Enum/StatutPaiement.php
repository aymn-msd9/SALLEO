<?php

namespace App\Enum;

enum StatutPaiement: string
{
    case Reussi = 'Réussi';
    case Echoue = 'Échoué';
    case Annule = 'Annulé';
}
