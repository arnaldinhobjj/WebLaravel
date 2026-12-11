<?php

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\FileSettingsController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\MaterialFileController;
use App\Models\Folder;
use App\Models\Material;
use App\Support\Attachables;
use App\Support\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Files: the library, each person's own files, versions, trash. Folder
// rules are checked in FileController (they differ per folder).
Route::prefix('files')->controller(FileController::class)->group(function () {
    Route::get('/', 'workspace')->middleware('can:workspace')->name('workspace.index');
    Route::get('/trash', 'workspaceTrash')->middleware('can:workspace')->name('workspace.trash');
    Route::get('/{folder}', 'workspaceFolder')->whereNumber('folder')->name('workspace.folder');
    Route::get('/search', 'search')->name('files.search');
    Route::post('/trash/empty', 'emptyTrash')->name('files.trash.empty');
    Route::post('/trash/{type}/{id}/restore', 'restoreFromTrash')->whereIn('type', ['file', 'folder'])->whereNumber('id')->name('files.trash.restore');

    // The old list view lived at /files/folders/{id}; keep its links working.
    Route::get('/folders/{folder}', fn (string $folder) => redirect('/files/'.$folder, 301))->whereNumber('folder');
    Route::post('/folders/{folder}/upload', 'upload')->name('files.upload');
    Route::post('/folders/{folder}/folders', 'createFolder')->name('files.folders.store');
    Route::patch('/folders/{folder}', 'renameFolder')->name('files.folders.rename');
    Route::delete('/folders/{folder}', 'destroyFolder')->name('files.folders.destroy');
    Route::get('/folders/{folder}/access', 'editAccess')->name('files.access.edit');
    Route::put('/folders/{folder}/access', 'updateAccess')->name('files.access.update');

    Route::get('/{file}/download', 'download')->whereNumber('file')->name('files.download');
    Route::get('/{file}/view', 'raw')->whereNumber('file')->name('files.raw');
    Route::get('/{file}/preview', 'preview')->whereNumber('file')->name('files.preview');
    Route::get('/{file}/history', 'history')->whereNumber('file')->name('files.history');
    Route::get('/{file}/versions/{version}/download', 'downloadVersion')->whereNumber(['file', 'version'])->name('files.versions.download');
    Route::post('/{file}/versions/{version}/restore', 'restoreVersion')->whereNumber(['file', 'version'])->name('files.versions.restore');
    Route::patch('/{file}', 'rename')->whereNumber('file')->name('files.rename');
    Route::patch('/{file}/move', 'move')->whereNumber('file')->name('files.move');
    Route::delete('/{file}', 'destroy')->whereNumber('file')->name('files.destroy');
});
// Files used to live at /workspace and /workspace-files, My files at /my-files; keep old links and bookmarks working.
Route::get('/{old}/{rest?}', fn (Request $request, string $old, ?string $rest = null) => redirect('/files'.($rest ? '/'.$rest : '').($request->getQueryString() ? '?'.$request->getQueryString() : ''), 301))
    ->whereIn('old', ['workspace', 'workspace-files'])->where('rest', 'trash|[0-9]+');
Route::get('/my-files', fn () => redirect()->route('workspace.folder', Folder::personalRootFor(CurrentUser::get()), 301))->middleware('can:my_files.view');
Route::post('/attachments/{type}/{id}', [AttachmentController::class, 'store'])
    ->whereIn('type', array_keys(Attachables::TYPES))->where('id', '[a-z0-9_-]{1,100}')->name('attachments.store');
Route::get('/files/settings', [FileSettingsController::class, 'edit'])->middleware('can:file_settings.view')->name('file-settings.edit');
Route::put('/files/settings', [FileSettingsController::class, 'update'])->middleware('can:file_settings.edit')->name('file-settings.update');

// Materials: composition, chemical, tensile and Charpy results, with the part's blueprint, photo and 3D model.
Route::prefix('materials')->name('materials.')->group(function () {
    Route::get('/', [MaterialController::class, 'index'])->middleware('can:materials.view')->name('index');
    Route::get('/{material}', [MaterialController::class, 'show'])->whereNumber('material')->middleware('can:materials.view')->name('show');
    Route::post('/{material}/files/{slot}', [MaterialFileController::class, 'store'])
        ->whereNumber('material')->whereIn('slot', array_keys(Material::FILE_SLOTS))->middleware('can:materials.edit')->name('files.store');
});
