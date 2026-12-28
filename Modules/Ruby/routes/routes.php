<?php

Route::get('login', 'ModuleController@getLogin')->name('login');
Route::post('login', 'ModuleController@postLogin');

Route::group(['middleware' => ['auth', 'can:ruby']], function () {

    Route::prefix('departments')->as('departments.')->group(function () {
        Route::get('/', 'DepartmentController@getIndex')->name('index');
        Route::post('/', 'DepartmentController@postIndex');
        Route::post('create', 'DepartmentController@postCreateOrUpdate')->name('create');
        Route::post('update', 'DepartmentController@postCreateOrUpdate')->name('update');
        Route::get('{department}', 'DepartmentController@getDepartment')->where('department', '[0-9]+')->name('department');
    });

    Route::prefix('contacts')->as('contacts.')->group(function () {
        Route::get('/', 'ContactController@getIndex')->name('index');
        Route::post('/', 'ContactController@postIndex');
        Route::post('create', 'ContactController@postCreateOrUpdate')->name('create');
        Route::post('update', 'ContactController@postCreateOrUpdate')->name('update');
        Route::post('delete', 'ContactController@postDelete')->name('delete');
        Route::post('restore', 'ContactController@postRestore')->name('restore');
        Route::post('applicants', 'ContactController@postApplicants')->name('applicants');
        Route::post('cities', 'ContactController@postCities')->name('cities');
        Route::get('image/{filename}', 'ContactController@getContactImage')->where('filename', '[a-zA-Z0-9._-]+')->name('image');
        Route::get('{contact}', 'ContactController@getContact')->where('contact', '[0-9]+')->name('contact');
        Route::post('search', 'ContactController@postSearch')->name('search');
        Route::get('structure', 'ContactController@getStructure')->name('structure');
    });

    Route::prefix('attendance')->as('attendance.')->group(function () {
        Route::get('/', 'AttendanceController@getIndex')->name('index');
        Route::post('/', 'AttendanceController@postIndex');
        Route::get('settings', 'AttendanceController@getSettings')->name('settings')->middleware('can:manage-attendance-settings');
        Route::post('settings', 'AttendanceController@postSettings')->name('settings.update')->middleware('can:manage-attendance-settings');
        Route::post('export', 'AttendanceController@postExport')->name('export');
    });

    Route::prefix('notices')->as('notices.')->group(function () {
        Route::get('/', 'NoticeController@getIndex')->name('index');
        Route::post('/', 'NoticeController@postIndex');
        Route::post('create', 'NoticeController@postCreateOrUpdate')->name('create')->middleware('can:manage-notices');
        Route::post('update', 'NoticeController@postCreateOrUpdate')->name('update')->middleware('can:manage-notices');
        Route::post('delete', 'NoticeController@postDelete')->name('delete')->middleware('can:manage-notices');
    });

    Route::prefix('leaves')->as('leaves.')->group(function () {
        Route::get('/', 'LeaveController@getIndex')->name('index');
        Route::post('/', 'LeaveController@postIndex');
        // Self-service: ownership and pending state are enforced in the controller.
        Route::post('request', 'LeaveController@postRequest')->name('request');
        Route::post('withdraw', 'LeaveController@postWithdraw')->name('withdraw');
        Route::post('create', 'LeaveController@postCreateOrUpdate')->name('create')->middleware('can:manage-leaves');
        Route::post('update', 'LeaveController@postCreateOrUpdate')->name('update')->middleware('can:manage-leaves');
        Route::post('approve', 'LeaveController@postApprove')->name('approve')->middleware('can:manage-leaves');
        Route::post('reject', 'LeaveController@postReject')->name('reject')->middleware('can:manage-leaves');
        Route::post('delete', 'LeaveController@postDelete')->name('delete')->middleware('can:manage-leaves');
    });

    Route::prefix('credentials')->as('credentials.')->group(function () {
        Route::get('/', 'CredentialController@getIndex')->name('index');
        Route::post('/', 'CredentialController@postIndex');
        // Two-tier visibility (FR-014) scopes the feed itself; writes are
        // HR-authoritative - manage-credential holders only.
        Route::post('create', 'CredentialController@postCreateOrUpdate')->name('create')->middleware('can:manage-credentials');
        Route::post('update', 'CredentialController@postCreateOrUpdate')->name('update')->middleware('can:manage-credentials');
        Route::post('delete', 'CredentialController@postDelete')->name('delete')->middleware('can:manage-credentials');
    });

    Route::prefix('components')->as('components.')->middleware('can:view-payroll')->group(function () {
        Route::get('/', 'ComponentController@getIndex')->name('index');
        Route::post('/', 'ComponentController@postIndex');
        Route::get('{component}', 'ComponentController@getComponent')->where('component', '[0-9]+')->name('component');
        // The payroll-domain manage tier (FR-009) - definitions are
        // reference data, edited by general/financial management and
        // accountants.
        Route::post('create', 'ComponentController@postCreateOrUpdate')->name('create')->middleware('can:manage-payroll-components');
        Route::post('update', 'ComponentController@postCreateOrUpdate')->name('update')->middleware('can:manage-payroll-components');
        Route::post('delete', 'ComponentController@postDelete')->name('delete')->middleware('can:manage-payroll-components');
    });

    Route::prefix('documents')->as('documents.')->group(function () {
        Route::get('download/{filename}', 'DocumentController@getDocument')->name('download');
    });

    Route::get('/', 'DashboardController@getIndex');
});
