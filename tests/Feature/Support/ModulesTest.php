<?php

use App\Domain\Administration\Enums\RoleName;
use App\Domain\Administration\Models\User;
use App\Filament\Admin\Pages\ManageModules;
use App\Support\Actions\Action;
use App\Support\Exceptions\ModuleDisabledException;
use App\Support\Modules\Module;
use App\Support\Modules\Modules;
use App\Support\Modules\SetModuleState;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Filament\PlanningOnlyPage;

use function Pest\Livewire\livewire;

class PlanningOnlyAction extends Action
{
    public bool $ran = false;

    protected function module(): Module
    {
        return Module::Planning;
    }

    public function execute(User $actor): void
    {
        $this->transact($actor, fn () => $this->ran = true);
    }
}

it('aktif secara bawaan', fn () => expect(array_filter(Module::cases(), app(Modules::class)->isEnabled(...)))->toHaveCount(5));

it('ditolak di web, API, Action, jadwal, dan menu setelah dimatikan, lalu pulih', function () {
    Route::get('/uji-modul', fn () => 'ok')->middleware('module:planning');
    Route::get('/api/uji-modul', fn () => ['ok' => true])->middleware('module:planning');
    $admin = superAdmin();
    $event = app(Schedule::class)->call(fn () => null)->whenModuleEnabled(Module::Planning);
    $action = new PlanningOnlyAction;

    $this->get('/uji-modul')->assertOk();
    expect($event->filtersPass(app()))->toBeTrue()->and(PlanningOnlyPage::canAccess())->toBeTrue();

    app(SetModuleState::class)->execute($admin, Module::Planning, false);

    $this->get('/uji-modul')->assertNotFound();
    $this->get('/api/uji-modul')->assertNotFound()->assertJsonStructure(['message']);
    expect($event->filtersPass(app()))->toBeFalse()
        ->and(PlanningOnlyPage::canAccess())->toBeFalse()
        ->and(fn () => $action->execute($admin))->toThrow(ModuleDisabledException::class)
        ->and($action->ran)->toBeFalse()
        ->and(app(Modules::class)->isEnabled(Module::Contract))->toBeTrue();

    app(SetModuleState::class)->execute($admin, Module::Planning, true);
    $action->execute($admin);
    $this->get('/uji-modul')->assertOk();
    expect($action->ran)->toBeTrue();
});

it('hanya diubah pemilik izin', function () {
    app(SetModuleState::class)->execute(internalUser(RoleName::ProcurementManager), Module::Contract, false);
})->throws(AuthorizationException::class);

it('diubah lewat layar dengan konfirmasi', function () {
    actingInAdmin(superAdmin());
    livewire(ManageModules::class)->callAction('toggle', arguments: ['module' => 'tendering'])->assertNotified();
    expect(app(Modules::class)->isEnabled(Module::Tendering))->toBeFalse();
});

it('tidak dapat diubah Auditor lewat layar', function () {
    actingInAdmin(internalUser(RoleName::Auditor));
    livewire(ManageModules::class)->assertActionHidden('toggle', ['module' => 'tendering']);
});
