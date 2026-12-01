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

    public function getViewData(): array
    {
        return [
            'open' => Consultation::isOpen(),
            'totals' => ConsultationStats::totals(),
            'rows' => ConsultationStats::projects(),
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
