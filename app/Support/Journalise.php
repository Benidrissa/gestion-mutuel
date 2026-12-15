<?php

namespace App\Support;

/**
 * Journalise automatiquement les créations, modifications et suppressions faites par un
 * compte de gestion (ou dans un contexte Journal::avec()).
 */
trait Journalise
{
    public static function bootJournalise(): void
    {
        static::created(fn ($modele) => Journal::auto($modele, 'created'));
        static::updated(fn ($modele) => Journal::auto($modele, 'updated'));
        static::deleted(fn ($modele) => Journal::auto($modele, 'deleted'));
    }
}
