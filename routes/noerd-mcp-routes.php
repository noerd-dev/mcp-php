<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Noerd\Helpers\RoutePrefix;
use Noerd\Mcp\CustomPages\McpConnectors;
use Noerd\Mcp\Http\Middleware\EnsureMcpEnabled;
use Noerd\Mcp\Resources\McpRequestResource;

Route::group(['prefix' => RoutePrefix::path('setup'), 'middleware' => ['noerd', EnsureMcpEnabled::ALIAS]], function (): void {
    Route::noerd('mcp-requests', McpRequestResource::class)->name('noerd-mcp.requests')->except(['create', 'store', 'edit', 'update', 'destroy', 'changed']);
});

Route::group(['prefix' => RoutePrefix::path('profile'), 'middleware' => ['noerd', EnsureMcpEnabled::ALIAS]], function (): void {
    Route::noerd('mcp-connectors', McpConnectors::class)->name('noerd-mcp.connectors');
});
