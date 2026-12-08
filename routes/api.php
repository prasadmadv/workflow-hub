<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\MyInvitationController;
use App\Http\Controllers\Api\V1\OrganizationClientController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\OrganizationMemberController;
use App\Http\Controllers\Api\V1\ProjectController;
use App\Http\Controllers\Api\V1\ProjectMemberController;
use App\Http\Controllers\Api\V1\TaskAssigneeController;
use App\Http\Controllers\Api\V1\TaskCommentController;
use App\Http\Controllers\Api\V1\TaskController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::post('/v1/register', [AuthController::class, 'register']);
Route::post('/v1/login', [AuthController::class, 'login']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/v1/logout', [AuthController::class, 'logout']);

    // Comment management
    Route::get('/v1/organizations/{organization}/projects/{project}/tasks/{task}/comments', [TaskCommentController::class, 'index']);
    Route::post('/v1/organizations/{organization}/projects/{project}/tasks/{task}/comments', [TaskCommentController::class, 'store']);
    Route::patch('/v1/organizations/{organization}/projects/{project}/tasks/{task}/comments/{comment}', [TaskCommentController::class, 'update']);
    Route::delete('/v1/organizations/{organization}/projects/{project}/tasks/{task}/comments/{comment}', [TaskCommentController::class, 'destroy']);

    // Task management
    Route::get('/v1/organizations/{organization}/projects/{project}/tasks', [TaskController::class, 'index']);
    Route::get('/v1/organizations/{organization}/projects/{project}/tasks/{task}', [TaskController::class, 'show']);
    Route::post('/v1/organizations/{organization}/projects/{project}/tasks', [TaskController::class, 'store']);
    Route::patch('/v1/organizations/{organization}/projects/{project}/tasks/{task}', [TaskController::class, 'update']);
    Route::delete('/v1/organizations/{organization}/projects/{project}/tasks/{task}', [TaskController::class, 'destroy']);
    Route::get('/v1/organizations/{organization}/projects/{project}/tasks/{task}/assignees', [TaskAssigneeController::class, 'index']);
    Route::post('/v1/organizations/{organization}/projects/{project}/tasks/{task}/assignees', [TaskAssigneeController::class, 'store']);
    Route::delete('/v1/organizations/{organization}/projects/{project}/tasks/{task}/assignees/{user}', [TaskAssigneeController::class, 'destroy']);

    // Project management
    Route::get('/v1/organizations/{organization}/projects', [ProjectController::class, 'index']);
    Route::get('/v1/organizations/{organization}/projects/{project}', [ProjectController::class, 'show']);
    Route::post('/v1/organizations/{organization}/projects', [ProjectController::class, 'store']);
    Route::patch('/v1/organizations/{organization}/projects/{project}', [ProjectController::class, 'update']);
    Route::delete('/v1/organizations/{organization}/projects/{project}', [ProjectController::class, 'destroy']);
    Route::get('/v1/organizations/{organization}/projects/{project}/members', [ProjectMemberController::class, 'index']);
    Route::post('/v1/organizations/{organization}/projects/{project}/members', [ProjectMemberController::class, 'store']);
    Route::delete('/v1/organizations/{organization}/projects/{project}/members/{user}', [ProjectMemberController::class, 'destroy']);

    // Client management
    Route::get('/v1/organizations/{organization}/clients', [OrganizationClientController::class, 'index']);
    Route::get('/v1/organizations/{organization}/clients/{client}', [OrganizationClientController::class, 'show']);
    Route::post('/v1/organizations/{organization}/clients', [OrganizationClientController::class, 'store']);
    Route::patch('/v1/organizations/{organization}/clients/{client}', [OrganizationClientController::class, 'update']);
    Route::delete('/v1/organizations/{organization}/clients/{client}', [OrganizationClientController::class, 'destroy']);

    // Organization management
    Route::post('/v1/organizations', [OrganizationController::class, 'store']);
    Route::get('/v1/organizations', [OrganizationController::class, 'index']);
    Route::get('/v1/organizations/{organization}', [OrganizationController::class, 'show']);
    Route::patch('/v1/organizations/{organization}', [OrganizationController::class, 'update']);

    // Organization Membership management
    Route::get('/v1/organizations/{organization}/members', [OrganizationMemberController::class, 'index']);
    Route::post('/v1/organizations/{organization}/members', [OrganizationMemberController::class, 'store']);
    Route::delete('/v1/organizations/{organization}/members/{membership}', [OrganizationMemberController::class, 'destroy']);
    Route::patch('/v1/organizations/{organization}/members/{membership}/suspend', [OrganizationMemberController::class, 'suspend']);
    Route::patch('/v1/organizations/{organization}/members/{membership}/reactivate', [OrganizationMemberController::class, 'reactivate']);
    Route::post('/v1/organizations/{organization}/transfer-ownership', [OrganizationMemberController::class, 'transfer']);

    // Personal invitations
    Route::get('/v1/my/invitations', [MyInvitationController::class, 'index']);
    Route::post('/v1/my/invitations/{membership}/accept', [MyInvitationController::class, 'accept']);
    Route::delete('/v1/my/invitations/{membership}/decline', [MyInvitationController::class, 'decline']);

});
