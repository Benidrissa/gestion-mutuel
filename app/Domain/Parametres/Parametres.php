<?php

namespace App\Domain\Parametres;

use App\Models\Setting;
use App\Models\User;
use App\Support\Journal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use RuntimeException;

/**
 * Lecture et écriture des paramètres datés (R12).
 *
 * La valeur applicable à une date est celle dont la date d'effet est la plus récente sans
 * dépasser cette date. Une modification ne change jamais une somme déjà due : les sommes
 * dues sont calculées une fois, à leur création, avec la valeur en vigueur ce jour-là.
 */
class Parametres
{
    /** @var array<string, int|bool> */
    private array $cache = [];

    public function valeur(Parametre $parametre, CarbonInterface|string|null $date = null): int|bool
    {
        $jour = self::jour($date);
        $cle = $parametre->value.'|'.$jour;

        if (! array_key_exists($cle, $this->cache)) {
            $ligne = Setting::query()
                ->where('key', $parametre->value)
                ->whereDate('effective_from', '<=', $jour)
                ->orderByDesc('effective_from')
                ->orderByDesc('id')
                ->first();

            if ($ligne === null) {
                throw new RuntimeException("Aucune valeur du paramètre « {$parametre->value} » en vigueur le {$jour}.");
            }

            $this->cache[$cle] = $parametre->convertir($ligne->value);
        }

        return $this->cache[$cle];
    }

    public function entier(Parametre $parametre, CarbonInterface|string|null $date = null): int
    {
        return (int) $this->valeur($parametre, $date);
    }

    public function oui(Parametre $parametre, CarbonInterface|string|null $date = null): bool
    {
        return (bool) $this->valeur($parametre, $date);
    }

    /** Ligne en vigueur (pour afficher « en vigueur depuis »). */
    public function ligneEnVigueur(Parametre $parametre, CarbonInterface|string|null $date = null): ?Setting
    {
        return Setting::query()
            ->where('key', $parametre->value)
            ->whereDate('effective_from', '<=', self::jour($date))
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();
    }

    /** Valeur programmée pour plus tard, s'il y en a une. */
    public function prochaineValeur(Parametre $parametre, CarbonInterface|string|null $date = null): ?Setting
    {
        return Setting::query()
            ->where('key', $parametre->value)
            ->whereDate('effective_from', '>', self::jour($date))
            ->orderBy('effective_from')
            ->first();
    }

    /** @return Collection<int, Setting> */
    public function historique(Parametre $parametre): Collection
    {
        return Setting::query()
            ->where('key', $parametre->value)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Enregistre une nouvelle valeur à partir d'une date d'effet. L'ancienne valeur reste
     * dans l'historique et continue de s'appliquer avant cette date.
     */
    public function definir(Parametre $parametre, int|bool $valeur, CarbonInterface|string $effetLe, ?User $par = null): Setting
    {
        if ($parametre->type() !== 'booleen' && (int) $valeur < 0) {
            throw new InvalidArgumentException('La valeur doit être positive.');
        }

        $setting = Journal::avec('parametre.modifie', null, fn () => Setting::create([
            'key' => $parametre->value,
            'value' => $parametre->stocker($valeur),
            'effective_from' => self::jour($effetLe),
            'created_by' => $par?->id,
        ]));

        $this->oublier();

        return $setting;
    }

    public function oublier(): void
    {
        $this->cache = [];
    }

    private static function jour(CarbonInterface|string|null $date): string
    {
        if ($date === null) {
            return CarbonImmutable::today()->toDateString();
        }

        return $date instanceof CarbonInterface ? $date->toDateString() : CarbonImmutable::parse($date)->toDateString();
    }
}
