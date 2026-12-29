<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\GeorefController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ExploreController;
use App\Http\Controllers\LeaderboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DatasetController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\UserProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('/lang/{locale}', function (string $locale) {
    if (array_key_exists($locale, \App\Http\Middleware\SetLocale::SUPPORTED)) {
        session(['locale' => $locale]);
        if (auth()->check()) {
            auth()->user()->update(['locale' => $locale]);
        }
    }
    return back();
})->name('lang.switch');

Route::get('/about', fn() => view('about'))->name('about');
Route::get('/how-it-works', function () {
    $levels = \App\Models\UserLevel::orderBy('sort_order')->get();
    $validationThreshold = (int) \App\Models\PlatformSetting::get('validation_threshold', 60);
    return view('how-it-works', compact('levels', 'validationThreshold'));
})->name('how-it-works');
Route::get('/extension', fn() => view('extension'))->name('extension');
Route::get('/privacy', fn() => view('privacy'))->name('privacy');
Route::get('/terms', fn() => view('terms'))->name('terms');
Route::get('/cite', fn() => view('cite'))->name('cite');
Route::get('/georeferencing-guide', fn() => view('georeferencing-guide'))->name('georeferencing-guide');

Route::get('/api-docs', function () {
    return view('api-docs');
})->name('api-docs');

Route::get('/api-docs/swagger', function () {
    return view('api-docs-swagger');
})->name('api-docs.swagger');

Route::get('/datasets', [DatasetController::class, 'index'])->name('datasets');
Route::get('/projects', [ProjectController::class, 'index'])->name('projects');
Route::get('/projects/{project}', [ProjectController::class, 'show'])->name('projects.show')->where('project', '[0-9]+');
Route::get('/leaderboard', [LeaderboardController::class, 'index'])->name('leaderboard');
Route::get('/user/{id}', [UserProfileController::class, 'show'])->name('user.profile')->where('id', '[0-9]+');
Route::get('/explore', [ExploreController::class, 'index'])->name('explore');
Route::get('/stats', [\App\Http\Controllers\StatsController::class, 'index'])->name('stats');
Route::get('/activity', [\App\Http\Controllers\ActivityController::class, 'index'])->name('activity');
Route::get('/impact', [\App\Http\Controllers\ImpactController::class, 'index'])->name('impact');

// Georeferencing (public)
Route::get('/georef', [GeorefController::class, 'index'])->name('georef.index');
Route::get('/georef/next', [GeorefController::class, 'next'])->name('georef.next');
Route::post('/georef/submit', [GeorefController::class, 'submit'])->name('georef.submit');
Route::post('/georef/propagate-similar', [GeorefController::class, 'propagateSimilar'])->name('georef.propagate-similar');
Route::post('/georef/group/{group}/dismiss-system-suggestions', [GeorefController::class, 'dismissSystemSuggestions'])->name('georef.dismiss-system-suggestions')->middleware('auth');
Route::post('/georef/validate/{suggestion}', [GeorefController::class, 'validate'])->name('georef.validate');
Route::post('/georef/agree-with/{suggestion}', [GeorefController::class, 'agreeWith'])->name('georef.agree-with');
Route::delete('/georef/suggestion/{suggestion}', [GeorefController::class, 'destroySuggestion'])->name('georef.suggestion.destroy')->middleware('auth');
Route::delete('/georef/validation/{validation}', [GeorefController::class, 'revokeValidation'])->name('georef.validation.revoke')->middleware('auth');
Route::post('/georef/comment', [GeorefController::class, 'comment'])->name('georef.comment')->middleware('auth');

Route::get('/georef/group/{id}', [GeorefController::class, 'group'])->name('georef.group');
Route::get('/georef/group/{id}/ungeoref-occurrences', [GeorefController::class, 'groupUngeorefOccurrences'])->name('georef.group.ungeoref');
Route::get('/georef/group/{id}/occurrences', [GeorefController::class, 'groupAllOccurrences'])->name('georef.group.occurrences');
Route::get('/georef/suggestion/{suggestion}/georef-occurrences', [GeorefController::class, 'suggestionGeorefOccurrences'])->name('georef.suggestion.georef');
Route::get('/georef/suggestion/{suggestion}/votes', [GeorefController::class, 'suggestionVotes'])->name('georef.suggestion.votes');
Route::get('/georef/occurrences-by-ids', [GeorefController::class, 'occurrencesByIds'])->name('georef.occurrences-by-ids');
Route::post('/georef/group/{groupId}/not-georeferenceable', [GeorefController::class, 'markGroupNotGeoreferenceable'])->name('georef.group.not-georeferenceable');
Route::delete('/georef/group/{groupId}/not-georeferenceable', [GeorefController::class, 'unmarkGroupNotGeoreferenceable'])->name('georef.group.not-georeferenceable.undo');

Route::get('/georef/detect-location', [GeorefController::class, 'detectLocation'])->name('georef.detect-location');
Route::get('/georef/search-locality', [GeorefController::class, 'searchLocality'])->name('georef.search-locality');
Route::get('/georef/search-focus-areas', [GeorefController::class, 'searchFocusAreas'])->name('georef.search-focus-areas');
Route::get('/georef/search-georeferenced-localities', [GeorefController::class, 'searchGeoreferencedLocalities'])->name('georef.search-georeferenced-localities');
Route::get('/georef/occurrence/{key}', [GeorefController::class, 'findByGbifKey'])->name('georef.occurrence');

Route::post('/georef/sync', [GeorefController::class, 'sync'])->name('georef.sync');
Route::get('/georef/iiif-proxy', [GeorefController::class, 'iiifProxy'])->name('georef.iiif-proxy');

// Browser extension embed
Route::get('/embed/occurrence/{gbifKey}', [\App\Http\Controllers\EmbedController::class, 'occurrence'])->name('embed.occurrence');

// Auth routes
Route::get('/auth/redirect/{provider}', [App\Http\Controllers\Auth\SocialiteController::class, 'redirect'])
    ->name('auth.social.redirect');
Route::get('/auth/callback/{provider}', [App\Http\Controllers\Auth\SocialiteController::class, 'callback'])
    ->name('auth.social.callback');

// Authenticated routes
Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::patch('/dashboard/preferences', [DashboardController::class, 'updatePreferences'])->name('dashboard.preferences');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/timezone', [ProfileController::class, 'updateTimezone'])->name('profile.timezone');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::delete('/profile/orcid', [ProfileController::class, 'disconnectOrcid'])->name('profile.orcid.disconnect');
    Route::post('/profile/avatar', [ProfileController::class, 'uploadAvatar'])->name('profile.avatar.upload');
    Route::delete('/profile/avatar', [ProfileController::class, 'removeAvatar'])->name('profile.avatar.remove');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('/notifications/{notification}/open', [NotificationController::class, 'open'])->name('notifications.open')->where('notification', '[0-9]+');

    Route::get('/projects/create', [ProjectController::class, 'create'])->name('projects.create');
    Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('/projects/{project}/edit', [ProjectController::class, 'edit'])->name('projects.edit')->where('project', '[0-9]+');
    Route::put('/projects/{project}', [ProjectController::class, 'update'])->name('projects.update')->where('project', '[0-9]+');
    Route::delete('/projects/{project}', [ProjectController::class, 'destroy'])->name('projects.destroy')->where('project', '[0-9]+');
});

// Admin routes
Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [App\Http\Controllers\Admin\DashboardController::class, 'index'])->name('dashboard');
    Route::resource('user-levels', App\Http\Controllers\Admin\UserLevelController::class);
    Route::resource('settings', App\Http\Controllers\Admin\PlatformSettingController::class);
    Route::resource('users', App\Http\Controllers\Admin\UserController::class);
});

// Social auth
Route::get('/auth/{provider}/redirect', [App\Http\Controllers\Auth\SocialiteController::class, 'redirect'])->name('socialite.redirect');
Route::get('/auth/{provider}/callback', [App\Http\Controllers\Auth\SocialiteController::class, 'callback'])->name('socialite.callback');

require __DIR__.'/auth.php';