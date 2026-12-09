<?php

use App\Http\Controllers\Audit\Admin\AuditController;
use Illuminate\Support\Facades\Route;

Route::get('/audit-log', [AuditController::class, 'index'])->middleware('can:admin.audit')->name('audit-log.index');
