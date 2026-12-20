<?php

use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\GisMapController as AdminGisMapController;
use App\Http\Controllers\Admin\IncidentClusterController;
use App\Http\Controllers\Admin\IncidentController as AdminIncidentController;
use App\Http\Controllers\Admin\Master\CaseStatusController;
use App\Http\Controllers\Admin\Master\CheckpointController;
use App\Http\Controllers\Admin\Master\ForestAreaController;
use App\Http\Controllers\Admin\Master\IncidentTypeController;
use App\Http\Controllers\Admin\Master\RiskLevelController;
use App\Http\Controllers\Admin\PatrolController as AdminPatrolController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Citizen\HomeController as CitizenHomeController;
use App\Http\Controllers\Citizen\IncidentController as CitizenIncidentController;
use App\Http\Controllers\EvidenceController;
use App\Http\Controllers\EvidenceTestController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Ranger\GisMapController as RangerGisMapController;
use App\Http\Controllers\Ranger\HomeController as RangerHomeController;
use App\Http\Controllers\Ranger\IncidentController as RangerIncidentController;
use App\Http\Controllers\Ranger\OfflineBootstrapController;
use App\Http\Controllers\Ranger\PatrolController as RangerPatrolController;
use App\Http\Controllers\Ranger\PatrolFieldRecordController;
use App\Http\Controllers\Ranger\SyncController as RangerSyncController;
use App\Http\Controllers\SyncRecordController;
use App\Support\RoleHome;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

Route::get('/', function (RoleHome $roleHome, Request $request): RedirectResponse|View {
    if (app()->isLocal() && $request->boolean('styleguide')) {
        return view('styleguide');
    }

    if (auth()->check()) {
        return redirect($roleHome->url(auth()->user()));
    }

    return view('landing');
})->name('landing');

Route::view('/offline', 'offline')->name('offline');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store']);
});

Route::post('/logout', LogoutController::class)
    ->middleware('auth')
    ->name('logout');

Route::middleware(['auth', 'active', 'role:citizen|ranger'])->prefix('sync')->name('sync.')->group(function () {
    Route::get('/', [SyncRecordController::class, 'index'])->name('index');
    Route::post('/evidence', [SyncRecordController::class, 'uploadEvidence'])->name('evidence');
    Route::get('/{syncRecord}', [SyncRecordController::class, 'show'])->name('show');
    Route::post('/', [SyncRecordController::class, 'store'])->name('store');
    Route::post('/process', [SyncRecordController::class, 'process'])->name('process');
    Route::post('/{syncRecord}/retry', [SyncRecordController::class, 'retry'])->name('retry');
});

Route::middleware(['auth', 'active'])->group(function () {
    Route::get('/bukti/{evidence}', EvidenceController::class)->name('evidence.show');
    Route::get('/notifikasi', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifikasi/tandai-semua-dibaca', [NotificationController::class, 'markAllRead'])->name('notifications.mark-all-read');
    Route::post('/notifikasi/{notification}/buka', [NotificationController::class, 'open'])->name('notifications.open');

    // Halaman Uji Komponen Upload Bukti (PBI 9).
    // Catatan: Route dan halaman ini akan dinonaktifkan setelah PBI 10 (Submit Laporan Insiden Terintegrasi) selesai diimplementasikan.
    Route::get('/uji-bukti', [EvidenceTestController::class, 'index'])->name('evidence.test');
    Route::post('/uji-bukti', [EvidenceTestController::class, 'store'])->name('evidence.test.store');
});

Route::middleware(['auth', 'active', 'role:citizen'])->prefix('citizen')->name('citizen.')->group(function () {
    Route::get('/laporan', CitizenHomeController::class)->name('home');
    Route::get('/laporan/buat', [CitizenIncidentController::class, 'create'])->name('incidents.create');
    Route::post('/laporan', [CitizenIncidentController::class, 'store'])->name('incidents.store');
    Route::get('/laporan/{incident}', [CitizenIncidentController::class, 'show'])->name('incidents.show');
    Route::post('/sync', [RangerSyncController::class, 'store'])
        ->middleware('throttle:60,1')
        ->name('sync.store');
});

Route::middleware(['auth', 'active', 'role:ranger'])->prefix('ranger')->name('ranger.')->group(function () {
    Route::get('/', RangerHomeController::class)->name('home');
    Route::get('/offline/bootstrap', OfflineBootstrapController::class)->name('offline.bootstrap');
    Route::post('/sync', [RangerSyncController::class, 'store'])
        ->middleware('throttle:60,1')
        ->name('sync.store');
    Route::get('/patroli', [RangerPatrolController::class, 'index'])->name('patrols.index');
    Route::get('/patroli/{patrol}', [RangerPatrolController::class, 'show'])->name('patrols.show');
    Route::post('/patroli/{patrol}/mulai', [RangerPatrolController::class, 'start'])->name('patrols.start');
    Route::post('/patroli/{patrol}/akhiri', [RangerPatrolController::class, 'finish'])->name('patrols.finish');
    Route::get('/patroli/{patrol}/tracks', [RangerPatrolController::class, 'tracks'])->name('patrols.tracks.index');
    Route::post('/patroli/{patrol}/tracks', [RangerPatrolController::class, 'recordTrack'])->name('patrols.tracks.store');
    Route::post('/patroli/{patrol}/checkpoints/{plannedCheckpoint}', [PatrolFieldRecordController::class, 'checkpoint'])->name('patrols.checkpoints.visit');
    Route::post('/patroli/{patrol}/observasi', [PatrolFieldRecordController::class, 'observation'])->name('patrols.observations.store');
    Route::get('/laporan/buat', [RangerIncidentController::class, 'create'])->name('incidents.create');
    Route::post('/laporan', [RangerIncidentController::class, 'store'])->name('incidents.store');
    Route::get('/laporan/{incident}', [RangerIncidentController::class, 'show'])->name('incidents.show');
    Route::get('/kasus', [RangerIncidentController::class, 'index'])->name('cases.index');
    Route::get('/kasus/{incident}', [RangerIncidentController::class, 'show'])->name('cases.show');
    Route::get('/peta', [RangerGisMapController::class, 'index'])->name('gis.index');
    Route::get('/peta/data', [RangerGisMapController::class, 'data'])->name('gis.data');
    Route::post('/kasus/{incident}/mulai-verifikasi', [RangerIncidentController::class, 'startVerification'])->name('cases.start-verification');
    Route::post('/kasus/{incident}/pembaruan', [RangerIncidentController::class, 'submitInvestigation'])->name('cases.investigation-update');
    Route::post('/kasus/{incident}/status', [RangerIncidentController::class, 'updateStatus'])->name('cases.update-status');
});

Route::middleware(['auth', 'active', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    // PBI-03: Route manajemen pengguna Admin.
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/peta-gis', [AdminGisMapController::class, 'index'])->name('gis.index');
    Route::get('/peta-gis/data', [AdminGisMapController::class, 'data'])->name('gis.data');
    Route::get('/kasus', [AdminIncidentController::class, 'index'])->name('incidents.index');
    Route::get('/kasus/{incident}', [AdminIncidentController::class, 'show'])->name('incidents.show');
    Route::post('/kasus/{incident}/status', [AdminIncidentController::class, 'updateStatus'])->name('incidents.update-status');
    Route::post('/kasus/{incident}/tugaskan', [AdminIncidentController::class, 'assign'])->name('incidents.assign');
    Route::get('/laporan', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/laporan/pdf', [ReportController::class, 'export'])->name('reports.pdf');
    Route::get('/pengelompokan-insiden', [IncidentClusterController::class, 'index'])->name('incident-clusters.index');
    Route::get('/pengelompokan-insiden/riwayat', [IncidentClusterController::class, 'history'])->name('incident-clusters.history');
    Route::get('/pengelompokan-insiden/{cluster}', [IncidentClusterController::class, 'show'])
        ->whereNumber('cluster')->name('incident-clusters.show');
    Route::post('/pengelompokan-insiden/proses', [IncidentClusterController::class, 'process'])->name('incident-clusters.process');
    Route::post('/pengelompokan-insiden/{cluster}/koreksi', [IncidentClusterController::class, 'correct'])
        ->whereNumber('cluster')->name('incident-clusters.correct');
    Route::get('/patroli', [AdminPatrolController::class, 'index'])->name('patrols.index');
    Route::post('/patroli', [AdminPatrolController::class, 'store'])->name('patrols.store');
    Route::get('/patroli/{patrol}', [AdminPatrolController::class, 'show'])->name('patrols.show');
    Route::get('/patroli/{patrol}/tracks', [AdminPatrolController::class, 'tracks'])->name('patrols.tracks.index');
    Route::get('/area-hutan/{area}/checkpoints', [AdminPatrolController::class, 'checkpoints'])->name('patrols.checkpoints');

    Route::get('/pengguna', [UserController::class, 'index'])->name('users.index');
    Route::get('/pengguna/buat', [UserController::class, 'create'])->name('users.create');
    Route::post('/pengguna', [UserController::class, 'store'])->name('users.store');
    Route::get('/pengguna/{user}', [UserController::class, 'edit']);
    Route::get('/pengguna/{user}/ubah', [UserController::class, 'edit'])->name('users.edit');
    Route::put('/pengguna/{user}', [UserController::class, 'update'])->name('users.update');
    Route::delete('/pengguna/{user}', [UserController::class, 'destroy'])->name('users.destroy');
    Route::post('/pengguna/{user}/pulihkan', [UserController::class, 'restore'])
        ->withTrashed()
        ->name('users.restore');

    Route::prefix('master')->name('master.')->group(function () {
        // PBI-04: Route CRUD master data dan status kasus read-only.
        Route::get('/', fn () => redirect()->route('admin.master.forest-areas.index'));

        // Kawasan Hutan
        Route::get('/kawasan', [ForestAreaController::class, 'index'])->name('forest-areas.index');
        Route::get('/kawasan/buat', [ForestAreaController::class, 'create'])->name('forest-areas.create');
        Route::post('/kawasan', [ForestAreaController::class, 'store'])->name('forest-areas.store');
        Route::get('/kawasan/{forest_area}', [ForestAreaController::class, 'edit']);
        Route::get('/kawasan/{forest_area}/ubah', [ForestAreaController::class, 'edit'])->name('forest-areas.edit');
        Route::put('/kawasan/{forest_area}', [ForestAreaController::class, 'update'])->name('forest-areas.update');
        Route::delete('/kawasan/{forest_area}', [ForestAreaController::class, 'destroy'])->name('forest-areas.destroy');
        Route::post('/kawasan/{forest_area}/pulihkan', [ForestAreaController::class, 'restore'])
            ->withTrashed()
            ->name('forest-areas.restore');

        // Checkpoint
        Route::get('/checkpoint', [CheckpointController::class, 'index'])->name('checkpoints.index');
        Route::get('/checkpoint/buat', [CheckpointController::class, 'create'])->name('checkpoints.create');
        Route::post('/checkpoint', [CheckpointController::class, 'store'])->name('checkpoints.store');
        Route::get('/checkpoint/{checkpoint}', [CheckpointController::class, 'edit']);
        Route::get('/checkpoint/{checkpoint}/ubah', [CheckpointController::class, 'edit'])->name('checkpoints.edit');
        Route::put('/checkpoint/{checkpoint}', [CheckpointController::class, 'update'])->name('checkpoints.update');
        Route::delete('/checkpoint/{checkpoint}', [CheckpointController::class, 'destroy'])->name('checkpoints.destroy');
        Route::post('/checkpoint/{checkpoint}/pulihkan', [CheckpointController::class, 'restore'])
            ->withTrashed()
            ->name('checkpoints.restore');

        // Tipe Insiden
        Route::get('/tipe-insiden', [IncidentTypeController::class, 'index'])->name('incident-types.index');
        Route::get('/tipe-insiden/buat', [IncidentTypeController::class, 'create'])->name('incident-types.create');
        Route::post('/tipe-insiden', [IncidentTypeController::class, 'store'])->name('incident-types.store');
        Route::get('/tipe-insiden/{incident_type}', [IncidentTypeController::class, 'edit']);
        Route::get('/tipe-insiden/{incident_type}/ubah', [IncidentTypeController::class, 'edit'])->name('incident-types.edit');
        Route::put('/tipe-insiden/{incident_type}', [IncidentTypeController::class, 'update'])->name('incident-types.update');
        Route::delete('/tipe-insiden/{incident_type}', [IncidentTypeController::class, 'destroy'])->name('incident-types.destroy');
        Route::post('/tipe-insiden/{incident_type}/pulihkan', [IncidentTypeController::class, 'restore'])
            ->withTrashed()
            ->name('incident-types.restore');

        // Tingkat Risiko
        Route::get('/risiko', [RiskLevelController::class, 'index'])->name('risk-levels.index');
        Route::get('/risiko/buat', [RiskLevelController::class, 'create'])->name('risk-levels.create');
        Route::post('/risiko', [RiskLevelController::class, 'store'])->name('risk-levels.store');
        Route::get('/risiko/{risk_level}', [RiskLevelController::class, 'edit']);
        Route::get('/risiko/{risk_level}/ubah', [RiskLevelController::class, 'edit'])->name('risk-levels.edit');
        Route::put('/risiko/{risk_level}', [RiskLevelController::class, 'update'])->name('risk-levels.update');
        Route::post('/risiko/{risk_level}/toggle', [RiskLevelController::class, 'toggle'])->name('risk-levels.toggle');

        // Status Kasus (Read-Only)
        Route::get('/status', [CaseStatusController::class, 'index'])->name('case-statuses.index');
    });
});
