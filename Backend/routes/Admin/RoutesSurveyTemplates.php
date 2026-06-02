<?php

use App\Http\Controllers\Admin\SurveyTemplateController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')->group(function () {
    Route::get('/survey-templates', [SurveyTemplateController::class, 'index']);
    Route::get('/survey-templates/{surveyTemplate}', [SurveyTemplateController::class, 'show']);
    Route::post('/survey-templates', [SurveyTemplateController::class, 'store']);
    Route::put('/survey-templates/{surveyTemplate}', [SurveyTemplateController::class, 'update']);
    Route::delete('/survey-templates/{surveyTemplate}', [SurveyTemplateController::class, 'destroy']);
    Route::post('/survey-templates/{surveyTemplate}/toggle-active', [SurveyTemplateController::class, 'toggleActive']);
    Route::get('/survey-templates/{surveyTemplate}/analytics', [SurveyTemplateController::class, 'analytics']);
    Route::get('/survey-templates/{surveyTemplate}/responses', [SurveyTemplateController::class, 'responses']);
    Route::get('/survey-templates/{surveyTemplate}/drilldown', [SurveyTemplateController::class, 'drilldown']);
});
