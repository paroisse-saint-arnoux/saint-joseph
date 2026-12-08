<?php

namespace App\Filament\Pages;

use App\Filament\Resources\ConsultationProjects\ConsultationProjectResource;
use App\Models\ConsultationProject;
use App\Models\Setting;
use App\Support\Consultation;
use App\Support\ConsultationStats;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/** Suivi de la consultation sur les projets d'architecture : statistiques, commentaires, export Excel (les QR codes sont sous la liste des projets). */
class ManageConsultation extends Page
{
    /** Droit « Administration générale » (cases de la fiche utilisateur). */
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?string $navigationLabel = 'Consultation publique archis';

    protected static string|\UnitEnum|null $navigationGroup = 'Opérations spéciales';

    protected static ?string $title = 'Consultation publique archis';

    protected static ?string $slug = 'consultation';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.manage-consultation';

    /** Filtre des commentaires par projet (vide = tous). */
    public ?int $commentProject = null;

    /** Échelle affichée dans le tableau des résultats : overall (avis général), aesthetic, spiritual ou convivial. */
    public string $scale = 'overall';

    /** Tri du tableau des résultats : null (ordre des projets), average, favorable ou net (+2 moins −2). */
    public ?string $sortBy = null;

    public string $sortDir = 'desc';

    /** Clic sur l'en-tête Moyenne / Favorables / NPS : décroissant, puis croissant, puis ordre des projets. */
    public function sort(string $column): void
    {
        if (! in_array($column, ['average', 'favorable', 'net'], true)) {
            return;
        }

        if ($this->sortBy !== $column) {
            [$this->sortBy, $this->sortDir] = [$column, 'desc'];
        } elseif ($this->sortDir === 'desc') {
            $this->sortDir = 'asc';
        } else {
            [$this->sortBy, $this->sortDir] = [null, 'desc'];
        }
    }

    public function getViewData(): array
    {
        $scale = array_key_exists($this->scale, Consultation::SCALES) ? $this->scale : 'overall';
        $rows = ConsultationStats::projects($scale);

        if ($this->sortBy) {
            // Projets sans avis toujours en bas, quel que soit le sens.
            $rows = $rows->sort(function ($a, $b) {
                $x = $a[$this->sortBy];
                $y = $b[$this->sortBy];
                if ($x === null || $y === null) {
                    return ($x === null) <=> ($y === null);
                }

                return $this->sortDir === 'asc' ? $x <=> $y : $y <=> $x;
            })->values();
        }

        return [
            'open' => Consultation::isOpen(),
            'totals' => ConsultationStats::totals(),
            'scale' => $scale,
            'rows' => $rows,
            'comments' => ConsultationStats::comments(100, $this->commentProject),
            'projects' => ConsultationProject::forResults()->get(),
        ];
    }

    protected function getHeaderActions(): array
    {
        $open = Consultation::isOpen();

        return [
            Action::make('export')
                ->label('Export Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(fn () => response()->download(ConsultationStats::export(), 'consultation-projets-'.now()->format('Y-m-d').'.xlsx')->deleteFileAfterSend()),
            Action::make('projects')
                ->label('Administration')
                ->icon('heroicon-o-cog-6-tooth')
                ->color('gray')
                ->url(ConsultationProjectResource::getUrl()),
            Action::make('toggle')
                ->label($open ? 'Clore la consultation' : 'Rouvrir la consultation')
                ->icon($open ? 'heroicon-o-lock-closed' : 'heroicon-o-lock-open')
                ->color($open ? 'danger' : 'success')
                ->requiresConfirmation()
                ->modalDescription($open
                    ? 'Les personnes qui scannent le QR code verront « La consultation est terminée » et ne pourront plus voter. Les réponses sont conservées.'
                    : 'Les paroissiens pourront de nouveau donner et modifier leur avis.')
                ->action(function () use ($open) {
                    Setting::put('consultation', [...Setting::get('consultation', []), 'open' => ! $open]);
                    Notification::make()->title($open ? 'Consultation close' : 'Consultation rouverte')->success()->send();
                }),
        ];
    }
}
