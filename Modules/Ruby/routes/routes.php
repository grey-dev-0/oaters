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

    Route::prefix('documents')->as('documents.')->group(function () {
        Route::get('download/{filename}', 'DocumentController@getDocument')->name('download');
    });

    Route::get('/', 'DashboardController@getIndex');
});
