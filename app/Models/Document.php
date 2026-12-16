<?php

namespace App\Models;

use App\Enums\VisibiliteDocument;
use App\Support\Journalise;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Document à télécharger (statuts, règlement intérieur…), déposé par l'administrateur. */
class Document extends Model
{
    use Journalise;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['visibility' => VisibiliteDocument::class, 'file_size' => 'integer', 'position' => 'integer'];
    }

    /** @param  list<string>  $visibilites */
    public function scopeVisiblesPour(Builder $q, array $visibilites): Builder
    {
        return $q->whereIn('visibility', $visibilites)->orderBy('position')->orderBy('id');
    }

    /** « PDF », « JPG », « PNG ». */
    public function type(): string
    {
        return mb_strtoupper($this->file_extension);
    }

    /** « 240 Ko », « 1,2 Mo ». */
    public function taille(): string
    {
        $ko = $this->file_size / 1024;

        return $ko < 1000
            ? max(1, (int) round($ko))."\u{00A0}Ko"
            : number_format($ko / 1024, 1, ',', '')."\u{00A0}Mo";
    }

    /** Nom proposé au téléchargement : le titre sans accents ni espaces (« statuts-de-la-mcsd.pdf »). */
    public function nomTelechargement(): string
    {
        return (Str::slug($this->title) ?: 'document').'.'.$this->file_extension;
    }
}
