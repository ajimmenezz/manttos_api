<?php

use App\Http\Controllers\Api\ActivityTypeController;
use App\Http\Controllers\Api\StorageController;
use App\Http\Controllers\Api\AiChatController;
use App\Http\Controllers\Api\AiLogController;
use App\Http\Controllers\Api\AiSettingController;
use App\Http\Controllers\Api\AppSettingController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ChannelController;
use App\Http\Controllers\Api\KnowledgeController;
use App\Http\Controllers\Api\PortalKnowledgeController;
use App\Http\Controllers\Api\CaptureSimulatorController;
use App\Http\Controllers\Api\CaptureInboxController;
use App\Http\Controllers\Api\CaptureAgentRuleController;
use App\Http\Controllers\Api\SolicitanteController;
use App\Http\Controllers\Api\CaptureContactController;
use App\Http\Controllers\Api\AppChatController;
use App\Http\Controllers\Api\TelegramWebhookController;
use App\Http\Controllers\Api\WhatsAppWebhookController;
use App\Http\Controllers\Api\DeveloperTokenController;
use App\Http\Controllers\Api\WebhookEndpointController;
use App\Http\Controllers\Api\AdistImportController;
use App\Http\Controllers\Api\IntegrationController;
use App\Http\Controllers\Api\IntegrationInboundController;
use App\Http\Middleware\RequireWriteScope;
use App\Http\Controllers\Api\McpController;
use App\Http\Controllers\Api\MaintenanceActionPlanController;
use App\Http\Controllers\Api\MaintenanceActivityController;
use App\Http\Controllers\Api\AuditController;
use App\Http\Controllers\Api\ImpersonationController;
use App\Http\Controllers\Api\MaintenanceDashboardController;
use App\Http\Controllers\Api\MaintenanceReportController;
use App\Http\Controllers\Api\MediaController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\CustomCatalogController;
use App\Http\Controllers\Api\ClientController;
use App\Http\Controllers\Api\ClientEngineerController;
use App\Http\Controllers\Api\ClientUserController;
use App\Http\Controllers\Api\ClientSystemFieldController;
use App\Http\Controllers\Api\DeviceController;
use App\Http\Controllers\Api\DeviceScheduleController;
use App\Http\Controllers\Api\MaintenanceController;
use App\Http\Controllers\Api\DeviceImportExportController;
use App\Http\Controllers\Api\DeviceChangeRequestController;
use App\Http\Controllers\Api\DirectoryAnalyzerController;
use App\Http\Controllers\Api\DirectoryController;
use App\Http\Controllers\Api\EventCommentController;
use App\Http\Controllers\Api\AppErrorLogController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\EventMassController;
use App\Http\Controllers\Api\EventDashboardController;
use App\Http\Controllers\Api\ServiceSheetExportController;
use App\Http\Controllers\Api\EventTypeController;
use App\Http\Controllers\Api\ClssReportController;
use App\Http\Controllers\Api\ExecutiveReportController;
use App\Http\Controllers\Api\UserPreferenceController;
use App\Http\Controllers\Api\EventStatusController;
use App\Http\Controllers\Api\EventSlaController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\NotificationPreferenceController;
use App\Http\Controllers\Api\FloorPlanController;
use App\Http\Controllers\Api\SystemController;
use App\Http\Controllers\Api\WorkCalendarController;
use App\Http\Controllers\Api\PermissionController;
use App\Http\Controllers\Api\PersonnelReportController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ReportExportTemplateController;
use App\Http\Controllers\Api\ReportSectionController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\SiteController;
use App\Http\Controllers\Api\SyncController;
use App\Http\Controllers\Api\SnapshotController;
use App\Http\Controllers\Api\SiteEngineerController;
use App\Http\Controllers\Api\SiteUserController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\ConversationController;
use App\Http\Controllers\Api\ConversationLinkController;
use App\Http\Controllers\Api\DeviceTokenController;
use App\Http\Controllers\Api\MessageController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

// Configuración pública (sin auth — necesaria para login page y providers)
Route::get('/settings/public', [AppSettingController::class, 'publicIndex']);

// Rutas públicas
Route::post('/login', [AuthController::class, 'login']);
Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
Route::post('/reset-password', [AuthController::class, 'resetPassword']);

// Webhook público de Telegram (captación de eventos). Valida el secreto por header.
Route::post('/telegram/webhook/{channel}', [TelegramWebhookController::class, 'handle']);

// Webhook público de WhatsApp Cloud API (captación de eventos).
Route::get('/whatsapp/webhook',  [WhatsAppWebhookController::class, 'verify']);
Route::post('/whatsapp/webhook', [WhatsAppWebhookController::class, 'handle']);

// Entrada de integraciones externas (Odoo/Jira → nosotros). Autenticada por el secreto
// de entrada de cada integración; el controlador valida y encola el procesamiento.
Route::post('/integrations/{provider}/inbound', [IntegrationInboundController::class, 'handle']);

// Descarga de un respaldo con enlace TEMPORAL FIRMADO: la baja el navegador, no la
// app, así que no lleva token. La firma la emite /snapshots/{name}/download-link a
// un usuario con permiso, y el controlador revalida ese permiso al servir.
Route::get('/snapshots/{name}/file', [SnapshotController::class, 'file'])
    ->middleware('signed')
    ->name('snapshots.file');

// Avance de la importación, también con firma y también fuera de auth:sanctum: a
// media importación el esquema está borrado y el saneo vacía los tokens, así que un
// endpoint autenticado devolvería 401/500 justo cuando la pantalla necesita saber
// cómo va. La firma la emite el propio import a quien ya probó tener el permiso.
Route::get('/snapshots/import-progress', [SnapshotController::class, 'importProgress'])
    ->middleware('signed')
    ->name('snapshots.import-progress');

// Almacenamiento: ver/descargar y miniaturas con enlace TEMPORAL FIRMADO, porque
// <img>, <video> y una pestaña nueva no pueden mandar el token. La firma la emite
// /storage/files/{f}/link a quien ya tiene acceso y va ligada a ese usuario (`u`);
// el controlador revalida su acceso al servir.
Route::get('/storage/files/{file}/content', [StorageController::class, 'content'])
    ->middleware('signed')
    ->name('storage.content');
Route::get('/storage/files/{file}/thumbnail', [StorageController::class, 'thumbnail'])
    ->middleware('signed')
    ->name('storage.thumbnail');

// Errores de la app móvil. FUERA de auth:sanctum a propósito: el error que más
// urge capturar es el que ocurre sin sesión (o cuando se perdió), que es justo
// cuando el usuario no puede reportar nada. Si viene token se atribuye al usuario.
// Con throttle y todos los campos acotados en el controlador.
Route::post('/app-errors', [AppErrorLogController::class, 'store'])->middleware('throttle:30,1');

// Rutas protegidas
Route::middleware('auth:sanctum')->group(function () {

    Route::post('/logout', [AuthController::class, 'logout']);

    // Configuración del sistema
    Route::get('/settings',            [AppSettingController::class, 'index']);
    Route::get('/settings/tenants',    [AppSettingController::class, 'tenants']);
    Route::put('/settings',            [AppSettingController::class, 'update']);
    Route::post('/settings/test-mail', [AppSettingController::class, 'testMail']);

    // Asistente de IA — configuración (proveedor/modelo/API key + estimación de costo)
    Route::get('/ai/config', [AiSettingController::class, 'show']);
    Route::put('/ai/config', [AiSettingController::class, 'update']);

    // Asistente de IA — chat (disponible para cualquier usuario autenticado)
    Route::get('/ai/status',    [AiChatController::class, 'status']);
    Route::post('/ai/chat',         [AiChatController::class, 'send']);
    Route::post('/ai/chat/confirm', [AiChatController::class, 'confirm']);
    Route::post('/ai/feedback',     [AiChatController::class, 'feedback']);
    Route::get('/ai/reports/{report}', [AiChatController::class, 'report']);

    // Asistente de IA — registro/observabilidad (solo super-admin)
    Route::get('/ai/interactions',              [AiLogController::class, 'index']);
    Route::get('/ai/interactions/stats',        [AiLogController::class, 'stats']);
    Route::get('/ai/interactions/{interaction}', [AiLogController::class, 'show']);

    // Servidor MCP estándar (JSON-RPC 2.0). El mismo ToolRegistry, para clientes
    // MCP externos. Se autentica con el token del usuario (permisos heredados).
    Route::post('/mcp', [McpController::class, 'handle']);

    // Captación de eventos — líneas de mensajería (Telegram/WhatsApp) + agente.
    Route::get('/channels',                          [ChannelController::class, 'index']);
    Route::post('/channels',                         [ChannelController::class, 'store']);
    Route::put('/channels/{channel}',                [ChannelController::class, 'update']);
    Route::delete('/channels/{channel}',             [ChannelController::class, 'destroy']);
    Route::post('/channels/{channel}/verify-token',  [ChannelController::class, 'verifyToken']);
    Route::get('/channels/{channel}/conversations',   [ChannelController::class, 'conversations']);
    Route::get('/channels/{channel}/conversations/{conversation}/messages', [ChannelController::class, 'conversationMessages']);

    // Bandeja de captación (hilos persistentes de todas las líneas) + relevo humano.
    Route::get('/captacion/conversations',                          [CaptureInboxController::class, 'index']);
    Route::get('/captacion/conversations/{conversation}',           [CaptureInboxController::class, 'show']);
    Route::post('/captacion/conversations/{conversation}/messages', [CaptureInboxController::class, 'send']);
    Route::patch('/captacion/conversations/{conversation}/handling',[CaptureInboxController::class, 'setHandling']);

    // Reglas de comportamiento del agente (superadmin): se inyectan en el prompt del CaptureAgent.
    Route::get('/captacion/agent-rules',                 [CaptureAgentRuleController::class, 'index']);
    Route::get('/captacion/agent-rules/options',         [CaptureAgentRuleController::class, 'options']);
    Route::post('/captacion/agent-rules/analyze',        [CaptureAgentRuleController::class, 'analyze']);
    Route::post('/captacion/agent-rules',                [CaptureAgentRuleController::class, 'store']);
    Route::put('/captacion/agent-rules/{rule}',          [CaptureAgentRuleController::class, 'update']);
    Route::delete('/captacion/agent-rules/{rule}',       [CaptureAgentRuleController::class, 'destroy']);

    // Chat de asistente dentro de la app (usuario autenticado → mismo agente de captación).
    Route::get('/app-chat',       [AppChatController::class, 'index']);
    Route::post('/app-chat',      [AppChatController::class, 'send']);
    Route::get('/app-chat/poll',  [AppChatController::class, 'poll']);

    // Base de conocimiento de soporte (RAG por sistema/cliente) para el soporte de 1er nivel.
    Route::get('/knowledge',                       [KnowledgeController::class, 'index']);
    Route::get('/knowledge/options',               [KnowledgeController::class, 'options']);
    // Lector navegable de la base de conocimiento (equipo): artículos + búsqueda semántica.
    Route::get('/knowledge/articles',              [KnowledgeController::class, 'articles']);
    Route::get('/knowledge/topics',                [KnowledgeController::class, 'topics']);
    Route::get('/knowledge/articles/search',       [KnowledgeController::class, 'articleSearch']);
    Route::get('/knowledge/articles/{document}',   [KnowledgeController::class, 'article']);
    Route::post('/knowledge',                      [KnowledgeController::class, 'store']);
    Route::put('/knowledge/{document}',            [KnowledgeController::class, 'update']);
    Route::post('/knowledge/{document}/reingest',  [KnowledgeController::class, 'reingest']);
    Route::get('/knowledge/{document}/download',   [KnowledgeController::class, 'download']);
    Route::delete('/knowledge/{document}',         [KnowledgeController::class, 'destroy']);

    // Base de conocimiento en el PORTAL (autoservicio del solicitante).
    Route::get('/portal/knowledge',                [PortalKnowledgeController::class, 'index']);
    Route::get('/portal/knowledge/topics',         [PortalKnowledgeController::class, 'topics']);
    Route::get('/portal/knowledge/search',         [PortalKnowledgeController::class, 'search']);
    Route::get('/portal/knowledge/{document}',     [PortalKnowledgeController::class, 'show']);

    // Simulador del agente de captación (probar la IA sin canal real).
    Route::get('/captacion/simulator',             [CaptureSimulatorController::class, 'index']);
    Route::post('/captacion/simulator/start',      [CaptureSimulatorController::class, 'start']);
    Route::post('/captacion/simulator/message',    [CaptureSimulatorController::class, 'message']);
    Route::post('/captacion/simulator/reset',      [CaptureSimulatorController::class, 'reset']);

    // Contactos de captación etiquetados a cliente/sitio (bandeja + ficha cliente/sitio).
    Route::get('/captacion/contacts',            [CaptureContactController::class, 'index']);
    Route::post('/captacion/contacts',           [CaptureContactController::class, 'store']);
    Route::patch('/captacion/contacts/{contact}',[CaptureContactController::class, 'update']);
    Route::delete('/captacion/contacts/{contact}',[CaptureContactController::class, 'destroy']);

    // Calendario laboral (plan de acción): días/horas + festivos. Restringido a config.manage.
    Route::get('/work-calendar',                       [WorkCalendarController::class, 'show']);
    Route::put('/work-calendar',                       [WorkCalendarController::class, 'update']);
    Route::get('/work-calendar/holidays/suggest',      [WorkCalendarController::class, 'suggestHolidays']);
    Route::post('/work-calendar/holidays/bulk',        [WorkCalendarController::class, 'bulkStoreHolidays']);
    Route::post('/work-calendar/holidays',             [WorkCalendarController::class, 'storeHoliday']);
    Route::delete('/work-calendar/holidays/{holiday}', [WorkCalendarController::class, 'destroyHoliday']);

    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/change-password', [AuthController::class, 'changePassword']);

    // Auditoría del sistema (sensible; gateada por audit.view / superadmin).
    Route::get('/audit',         [AuditController::class, 'index']);
    Route::get('/audit/filters', [AuditController::class, 'filters']);

    // Errores de la app móvil (lectura y seguimiento). Estáticas antes del wildcard.
    Route::get('/app-errors',            [AppErrorLogController::class, 'index']);
    Route::get('/app-errors/filters',    [AppErrorLogController::class, 'filters']);
    Route::post('/app-errors/resolve',   [AppErrorLogController::class, 'resolve']);
    Route::get('/app-errors/{appError}', [AppErrorLogController::class, 'show']);

    // Suplantación de usuario (solo superadmin, web). Estáticas antes del wildcard {user}.
    Route::get('/impersonate/users', [ImpersonationController::class, 'users']);
    Route::post('/impersonate/stop', [ImpersonationController::class, 'stop']);
    Route::post('/impersonate/{user}', [ImpersonationController::class, 'start']);

    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update']);

    // Llaves de API para desarrolladores (gestión desde la sesión del usuario).
    // El propio controlador veda a superadmin/admin.
    Route::get('/developer/tokens',         [DeveloperTokenController::class, 'index']);
    Route::post('/developer/tokens',        [DeveloperTokenController::class, 'store']);
    Route::delete('/developer/tokens/{id}', [DeveloperTokenController::class, 'destroy']);

    // Webhooks salientes (por cliente/sitio). El alcance lo cuida el controlador.
    Route::get('/developer/webhooks/options',            [WebhookEndpointController::class, 'options']);
    Route::get('/developer/webhooks',                    [WebhookEndpointController::class, 'index']);
    Route::post('/developer/webhooks',                   [WebhookEndpointController::class, 'store']);
    Route::get('/developer/webhooks/{webhook}',          [WebhookEndpointController::class, 'show']);
    Route::patch('/developer/webhooks/{webhook}',        [WebhookEndpointController::class, 'update']);
    Route::delete('/developer/webhooks/{webhook}',       [WebhookEndpointController::class, 'destroy']);
    Route::post('/developer/webhooks/{webhook}/regenerate-secret', [WebhookEndpointController::class, 'regenerateSecret']);
    Route::post('/developer/webhooks/{webhook}/test',    [WebhookEndpointController::class, 'test']);
    Route::get('/developer/webhooks/{webhook}/deliveries', [WebhookEndpointController::class, 'deliveries']);

    // Integraciones externas (Odoo, Jira, …). Config global o por cliente; superadmin-only.
    Route::get('/developer/integrations',           [IntegrationController::class, 'index']);
    Route::put('/developer/integrations',           [IntegrationController::class, 'upsert']);
    Route::post('/developer/integrations/{integration}/test', [IntegrationController::class, 'test']);
    Route::post('/developer/integrations/{integration}/action', [IntegrationController::class, 'action']);
    Route::post('/developer/integrations/{integration}/regenerate-inbound-secret', [IntegrationController::class, 'regenerateInboundSecret']);
    Route::get('/developer/integrations/{integration}/logs', [IntegrationController::class, 'logs']);
    Route::delete('/developer/integrations/{integration}', [IntegrationController::class, 'destroy']);

    // Importación desde ADIST3 (sistema anterior). Superadmin-only (integrations.import-external).
    Route::get('/developer/imports/adist/options',  [AdistImportController::class, 'options']);
    Route::post('/developer/imports/adist/task-types', [AdistImportController::class, 'taskTypes']);
    Route::post('/developer/imports/adist/fields',  [AdistImportController::class, 'fields']);
    Route::post('/developer/imports/adist/preview', [AdistImportController::class, 'preview']);
    Route::post('/developer/imports/adist/task',    [AdistImportController::class, 'task']);
    Route::post('/developer/imports/adist/commit',  [AdistImportController::class, 'commit']);
    Route::post('/developer/imports/adist/ai-match', [AdistImportController::class, 'aiMatch']);

    // Permisos
    Route::get('/permissions', [PermissionController::class, 'index']);
    Route::get('/permissions/flat', [PermissionController::class, 'flat']);

    // Roles
    Route::apiResource('/roles', RoleController::class);
    Route::post('/roles/{role}/permissions', [RoleController::class, 'syncPermissions']);
    Route::post('/roles/{role}/restore', [RoleController::class, 'restore'])->withTrashed();

    // Usuarios
    Route::apiResource('/users', UserController::class);
    Route::post('/users/{user}/toggle-status', [UserController::class, 'toggleStatus']);
    Route::post('/users/{user}/restore', [UserController::class, 'restore'])->withTrashed();
    Route::post('/users/{user}/send-temp-password', [UserController::class, 'sendTempPassword']);
    Route::post('/users/{user}/access-link',        [UserController::class, 'accessLink']);

    // Solicitantes (usuarios de portal / autoservicio) — gestión con alcance + importación.
    Route::get('/solicitantes',                       [SolicitanteController::class, 'index']);
    Route::post('/solicitantes',                      [SolicitanteController::class, 'store']);
    Route::get('/solicitantes/import/template',       [SolicitanteController::class, 'importTemplate']);
    Route::post('/solicitantes/import',               [SolicitanteController::class, 'import']);
    Route::put('/solicitantes/{user}',                [SolicitanteController::class, 'update']);
    Route::delete('/solicitantes/{user}',             [SolicitanteController::class, 'destroy']);
    Route::post('/solicitantes/{user}/access-link',   [SolicitanteController::class, 'accessLink']);
    Route::post('/users/{user}/permissions', [UserController::class, 'assignPermissions']);

    // Clientes
    Route::get('/clients/all', [ClientController::class, 'all']);
    Route::apiResource('/clients', ClientController::class);
    Route::post('/clients/{client}/toggle-status', [ClientController::class, 'toggleStatus']);
    Route::post('/clients/{client}/restore', [ClientController::class, 'restore'])->withTrashed();

    // Sitios — lista plana (acceso del usuario actual) + anidados en cliente
    Route::get('/sites', [SiteController::class, 'all']);
    // Directorios — lista plana scopeada por acceso del usuario (Operaciones → Directorios)
    Route::get('/directories', [DirectoryController::class, 'all']);

    // Analista de Directorio (limpieza de valores del directorio con IA opcional + Excel)
    // Solicitudes de cambio a los datos del directorio de un dispositivo (desde un evento)
    Route::get( '/device-change-requests',        [DeviceChangeRequestController::class, 'index']);
    Route::post('/device-change-requests',        [DeviceChangeRequestController::class, 'store']);
    Route::post('/device-change-requests/{deviceChangeRequest}/apply',  [DeviceChangeRequestController::class, 'apply']);
    Route::post('/device-change-requests/{deviceChangeRequest}/reject', [DeviceChangeRequestController::class, 'reject']);

    Route::get( '/directories/{directory}/analyzer/fields',  [DirectoryAnalyzerController::class, 'fields']);
    Route::post('/directories/{directory}/analyzer/analyze', [DirectoryAnalyzerController::class, 'analyze']);
    Route::post('/directories/{directory}/analyzer/apply',   [DirectoryAnalyzerController::class, 'apply']);
    Route::post('/directories/{directory}/analyzer/export',  [DirectoryAnalyzerController::class, 'exportExcel']);
    Route::post('/directories/{directory}/analyzer/import',  [DirectoryAnalyzerController::class, 'importExcel']);
    // Compact antes del apiResource para evitar que {site} capture la literal "compact"
    Route::get('/clients/{client}/sites/compact', [SiteController::class, 'compact']);
    Route::apiResource('/clients/{client}/sites', SiteController::class);
    Route::post('/clients/{client}/sites/{site}/toggle-status', [SiteController::class, 'toggleStatus']);
    Route::post('/clients/{client}/sites/{site}/restore', [SiteController::class, 'restore'])->withTrashed();

    // Administradores de cliente
    Route::get('/clients/{client}/admins', [ClientUserController::class, 'index']);
    Route::get('/clients/{client}/admins/candidates', [ClientUserController::class, 'candidates']);
    Route::post('/clients/{client}/admins', [ClientUserController::class, 'store']);
    Route::delete('/clients/{client}/admins/{user}', [ClientUserController::class, 'destroy']);

    // Ingenieros que atienden al cliente (→ todos sus sitios)
    Route::get('/clients/{client}/engineers', [ClientEngineerController::class, 'index']);
    Route::get('/clients/{client}/engineers/candidates', [ClientEngineerController::class, 'candidates']);
    Route::post('/clients/{client}/engineers', [ClientEngineerController::class, 'store']);
    Route::delete('/clients/{client}/engineers/{user}', [ClientEngineerController::class, 'destroy']);

    // Plantillas personalizadas por cliente (solo superadmin)
    Route::get('/clients/{client}/system-templates', [ClientSystemFieldController::class, 'systemsWithTemplates']);
    Route::prefix('/clients/{client}/systems/{system}')->group(function () {
        Route::get('/fields',                          [ClientSystemFieldController::class, 'index']);
        Route::post('/fields',                         [ClientSystemFieldController::class, 'store']);
        Route::post('/fields/reorder',                 [ClientSystemFieldController::class, 'reorder']);
        Route::put('/fields/{field}',                  [ClientSystemFieldController::class, 'update']);
        Route::post('/fields/{field}/toggle-status',   [ClientSystemFieldController::class, 'toggleStatus']);
        Route::post('/fields/{field}/toggle-dashboard',[ClientSystemFieldController::class, 'toggleDashboard']);
        Route::delete('/fields/{field}',               [ClientSystemFieldController::class, 'destroy']);
    });

    // Catálogos (industrias, tipos de sitio, etc.)
    Route::get('/catalogs', [CatalogController::class, 'index']);
    Route::get('/catalogs/active/{type}', [CatalogController::class, 'active']);
    // Exportar / importar tipos de dispositivo entre ambientes (antes del wildcard {catalog}).
    Route::get('/catalogs/device-types/export',  [CatalogController::class, 'exportDeviceTypes']);
    Route::post('/catalogs/device-types/import', [CatalogController::class, 'importDeviceTypes']);
    Route::get('/catalogs/{catalog}', [CatalogController::class, 'show']);
    Route::post('/catalogs', [CatalogController::class, 'store']);
    Route::put('/catalogs/{catalog}', [CatalogController::class, 'update']);
    Route::post('/catalogs/{catalog}/toggle-status', [CatalogController::class, 'toggleStatus']);
    Route::delete('/catalogs/{catalog}', [CatalogController::class, 'destroy']);

    // Catálogos/listas REUTILIZABLES del usuario (campo "Lista personalizada").
    Route::get('/custom-catalogs',          [CustomCatalogController::class, 'index']);
    Route::get('/custom-catalogs/options',  [CustomCatalogController::class, 'forFields']); // antes del wildcard
    Route::get('/custom-catalogs/options-template', [CustomCatalogController::class, 'optionsTemplate']);
    Route::post('/custom-catalogs/parse-options',   [CustomCatalogController::class, 'parseOptions']);
    Route::get('/custom-catalogs/{customCatalog}',         [CustomCatalogController::class, 'show']);
    Route::put('/custom-catalogs/{customCatalog}/options', [CustomCatalogController::class, 'updateOptions']);
    Route::post('/custom-catalogs',         [CustomCatalogController::class, 'store']);
    Route::put('/custom-catalogs/{customCatalog}',  [CustomCatalogController::class, 'update']);
    Route::post('/custom-catalogs/{customCatalog}/toggle-status', [CustomCatalogController::class, 'toggleStatus']);
    Route::delete('/custom-catalogs/{customCatalog}', [CustomCatalogController::class, 'destroy']);

    // Tipos de dispositivo → sistemas (API inversa)
    Route::get('/device-types/{catalog}/systems',       [SystemController::class, 'deviceTypeSystems']);
    Route::post('/device-types/{catalog}/systems/sync', [SystemController::class, 'syncDeviceTypeSystems']);
    Route::post('/device-types/{catalog}/merge',        [SystemController::class, 'mergeDeviceTypes']);

    // Configuración de sistemas (tipos de dispositivo + plantillas de campos)
    Route::prefix('/systems/{system}')->group(function () {
        Route::get('/device-types',         [SystemController::class, 'deviceTypes']);
        Route::post('/device-types/sync',   [SystemController::class, 'syncDeviceTypes']);
        Route::get('/device-types/active',  [SystemController::class, 'activeDeviceTypes']);
        Route::get('/activity-types',       [SystemController::class, 'activityTypes']);
        Route::get('/frequencies',          [SystemController::class, 'frequencies']);
        Route::post('/frequencies/sync',    [SystemController::class, 'syncFrequencies']);
        Route::get('/task-durations',       [SystemController::class, 'taskDurations']);
        Route::post('/task-durations/sync', [SystemController::class, 'syncTaskDurations']);
        Route::get('/fields',                          [SystemController::class, 'fields']);
        Route::post('/fields',                         [SystemController::class, 'storeField']);
        Route::post('/fields/reorder',                 [SystemController::class, 'reorderFields']);
        Route::get('/fields/{field}/impact',           [SystemController::class, 'fieldImpact']);
        Route::put('/fields/{field}',                  [SystemController::class, 'updateField']);
        Route::post('/fields/{field}/toggle-status',   [SystemController::class, 'toggleField']);
        Route::post('/fields/{field}/toggle-dashboard', [SystemController::class, 'toggleDashboard']);
        Route::post('/fields/{field}/toggle-bitacora',  [SystemController::class, 'toggleBitacora']);
        Route::post('/fields/{field}/toggle-event-report', [SystemController::class, 'toggleEventReport']);
        Route::post('/fields/{field}/toggle-service-sheet', [SystemController::class, 'toggleServiceSheet']);
        Route::delete('/fields/{field}',                [SystemController::class, 'destroyField']);
    });

    // Directorios de dispositivos (anidados en sitio)
    Route::apiResource('/clients/{client}/sites/{site}/directories', DirectoryController::class)->except(['destroy']);
    Route::post('/clients/{client}/sites/{site}/directories/{directory}/toggle-status', [DirectoryController::class, 'toggleStatus']);

    // Export / Import de dispositivos (registrar ANTES del apiResource para evitar colisión con {device})
    $devBase = '/clients/{client}/sites/{site}/directories/{directory}/devices';
    Route::get( "{$devBase}/export",         [DeviceImportExportController::class, 'export']);
    Route::post("{$devBase}/import/validate",[DeviceImportExportController::class, 'validateImport']);
    Route::get( "{$devBase}/filter-values",  [DeviceController::class, 'fieldValues']);
    Route::post("{$devBase}/import",          [DeviceImportExportController::class, 'import']);
    // Vaciar directorio / restaurar (estáticas ANTES del apiResource {device})
    Route::post("{$devBase}/archive-all",     [DeviceController::class, 'archiveAll']);
    Route::post("{$devBase}/restore-all",     [DeviceController::class, 'restoreAll']);

    // Dispositivos (anidados en directorio)
    Route::apiResource('/clients/{client}/sites/{site}/directories/{directory}/devices', DeviceController::class)->except(['destroy']);
    Route::post('/clients/{client}/sites/{site}/directories/{directory}/devices/{device}/toggle-status', [DeviceController::class, 'toggleStatus']);
    Route::post('/clients/{client}/sites/{site}/directories/{directory}/devices/{device}/restore', [DeviceController::class, 'restore']);

    // Media — upload y eliminación de imágenes
    Route::post('/media/upload',  [MediaController::class, 'upload']);
    Route::delete('/media',       [MediaController::class, 'destroy']);

    // Planos del sitio (imagen compartida) + sembrado de dispositivos por sistema
    $planBase = '/clients/{client}/sites/{site}/floor-plans';
    Route::get(   $planBase,                                  [FloorPlanController::class, 'index']);
    Route::post(  $planBase,                                  [FloorPlanController::class, 'store']);
    // estática ANTES de la dinámica {floorPlan} para evitar colisión
    Route::get(   "{$planBase}/placed-devices",              [FloorPlanController::class, 'placedDevices']);
    Route::get(   "{$planBase}/{floorPlan}",                  [FloorPlanController::class, 'show']);
    Route::put(   "{$planBase}/{floorPlan}",                  [FloorPlanController::class, 'update']);
    Route::delete("{$planBase}/{floorPlan}",                  [FloorPlanController::class, 'destroy']);
    Route::post(  "{$planBase}/{floorPlan}/toggle-status",    [FloorPlanController::class, 'toggleStatus']);
    Route::put(   "{$planBase}/{floorPlan}/directory-filter",  [FloorPlanController::class, 'saveDirectoryFilter']);
    Route::post(  "{$planBase}/{floorPlan}/placements",       [FloorPlanController::class, 'savePlacements']);
    Route::delete("{$planBase}/{floorPlan}/placements",       [FloorPlanController::class, 'clearPlacements']);
    Route::delete("{$planBase}/{floorPlan}/placements/{device}", [FloorPlanController::class, 'deletePlacement']);

    // Tipos de actividad — campos por sistema + asociación a sistemas
    Route::prefix('/activity-types/{activityType}/systems/{system}')->group(function () {
        Route::get('/fields',                        [ActivityTypeController::class, 'fields']);
        Route::post('/fields',                       [ActivityTypeController::class, 'storeField']);
        Route::post('/fields/reorder',               [ActivityTypeController::class, 'reorderFields']);
        Route::put('/fields/{field}',                [ActivityTypeController::class, 'updateField']);
        Route::post('/fields/{field}/toggle-status',  [ActivityTypeController::class, 'toggleField']);
        Route::post('/fields/{field}/toggle-bitacora',[ActivityTypeController::class, 'toggleBitacora']);
        Route::delete('/fields/{field}',              [ActivityTypeController::class, 'destroyField']);
        Route::post('/link',                         [ActivityTypeController::class, 'linkSystem']);
        Route::delete('/link',                       [ActivityTypeController::class, 'unlinkSystem']);
        // Automatizaciones a nivel actividad (genera actividad/evento al cumplir condiciones)
        Route::get('/automations',                   [ActivityTypeController::class, 'automations']);
        Route::get('/automations/active',            [ActivityTypeController::class, 'activeAutomations']); // runtime captura (web+móvil)
        Route::get('/automations/options',           [ActivityTypeController::class, 'automationOptions']);
        Route::post('/automations',                  [ActivityTypeController::class, 'storeAutomation']);
        Route::post('/automations/reorder',          [ActivityTypeController::class, 'reorderAutomations']);
        Route::put('/automations/{automation}',      [ActivityTypeController::class, 'updateAutomation']);
        Route::post('/automations/{automation}/toggle-status', [ActivityTypeController::class, 'toggleAutomation']);
        Route::delete('/automations/{automation}',   [ActivityTypeController::class, 'destroyAutomation']);
    });
    Route::get('/activity-types/{activityType}/systems', [ActivityTypeController::class, 'systemsWithFields']);

    // ─── Eventos: catálogo de TIPOS de evento + formulario por sistema ───
    Route::get('/event-types',                          [EventTypeController::class, 'index']);
    Route::post('/event-types',                         [EventTypeController::class, 'store']);
    Route::get('/event-types/{eventType}',              [EventTypeController::class, 'show']);
    Route::put('/event-types/{eventType}',              [EventTypeController::class, 'update']);
    Route::post('/event-types/{eventType}/toggle-status', [EventTypeController::class, 'toggleStatus']);
    Route::get('/event-types/{eventType}/systems',      [EventTypeController::class, 'systemsWithFields']);
    Route::get('/event-types/{eventType}/transitions',  [EventTypeController::class, 'transitions']);
    Route::post('/event-types/{eventType}/transitions', [EventTypeController::class, 'setTransitions']);
    Route::prefix('/event-types/{eventType}/systems/{system}')->group(function () {
        Route::get('/fields',                       [EventTypeController::class, 'fields']);
        Route::post('/fields',                      [EventTypeController::class, 'storeField']);
        Route::post('/fields/reorder',              [EventTypeController::class, 'reorderFields']);
        Route::put('/fields/{field}',               [EventTypeController::class, 'updateField']);
        Route::post('/fields/{field}/toggle-status', [EventTypeController::class, 'toggleField']);
        Route::post('/fields/{field}/toggle-report', [EventTypeController::class, 'toggleReport']);
        Route::post('/fields/{field}/toggle-service-sheet', [EventTypeController::class, 'toggleServiceSheet']);
        Route::post('/fields/{field}/toggle-bitacora', [EventTypeController::class, 'toggleBitacora']);
        Route::delete('/fields/{field}',            [EventTypeController::class, 'destroyField']);
        Route::post('/link',                        [EventTypeController::class, 'linkSystem']);
        Route::delete('/link',                      [EventTypeController::class, 'unlinkSystem']);

        // Automatizaciones de evento (server-side)
        Route::get('/automations',                   [EventTypeController::class, 'automations']);
        Route::get('/automations/options',           [EventTypeController::class, 'automationOptions']);
        Route::post('/automations',                  [EventTypeController::class, 'storeAutomation']);
        Route::post('/automations/reorder',          [EventTypeController::class, 'reorderAutomations']);
        Route::put('/automations/{automation}',      [EventTypeController::class, 'updateAutomation']);
        Route::post('/automations/{automation}/toggle-status', [EventTypeController::class, 'toggleAutomation']);
        Route::delete('/automations/{automation}',   [EventTypeController::class, 'destroyAutomation']);
    });

    // ─── Eventos: catálogo de ESTADOS + flujo general ───
    Route::get('/event-statuses',                          [EventStatusController::class, 'index']);
    Route::post('/event-statuses',                         [EventStatusController::class, 'store']);
    Route::put('/event-statuses/{eventStatus}',            [EventStatusController::class, 'update']);
    Route::post('/event-statuses/{eventStatus}/toggle-status', [EventStatusController::class, 'toggleStatus']);
    Route::post('/event-statuses/reorder',                 [EventStatusController::class, 'reorder']);
    Route::post('/event-statuses/transitions',             [EventStatusController::class, 'setTransitions']);

    // ─── Eventos: catálogo de SLA (matriz Impacto×Urgencia, niveles, objetivos, calendario) ───
    Route::get('/event-sla',                        [EventSlaController::class, 'index']);
    Route::get('/event-sla/settings',               [EventSlaController::class, 'settings']);
    Route::put('/event-sla/settings',               [EventSlaController::class, 'saveSettings']);
    Route::delete('/event-sla/settings/{client}',   [EventSlaController::class, 'deleteSettings']);
    Route::post('/event-sla/tiers',                 [EventSlaController::class, 'storeTier']);
    Route::put('/event-sla/tiers/{tier}',           [EventSlaController::class, 'updateTier']);
    Route::delete('/event-sla/tiers/{tier}',        [EventSlaController::class, 'destroyTier']);
    Route::post('/event-sla/tiers/reorder',         [EventSlaController::class, 'reorderTiers']);
    Route::put('/event-sla/status-tiers',           [EventSlaController::class, 'saveStatusTiers']);

    // ─── Eventos: operación (Operaciones → Eventos) ───
    Route::get('/events',                 [EventController::class, 'index']);
    Route::get('/events/form-fields',     [EventController::class, 'formFields']);  // antes del wildcard {event}
    Route::get('/events/dashboard',       [EventDashboardController::class, 'show']); // antes del wildcard {event}
    Route::get('/events/export',          [EventDashboardController::class, 'export']); // antes del wildcard {event}
    Route::get('/events/report-list',     [EventDashboardController::class, 'reportList']); // antes del wildcard {event}
    Route::get('/events/plan-devices',    [EventDashboardController::class, 'planDevices']); // antes del wildcard {event}
    Route::get('/events/report-pdf',      [EventDashboardController::class, 'reportPdf']); // antes del wildcard {event}
    // Sitios accesibles (selectores de hojas de servicio / bitácora) + Bitácora de eventos
    Route::get('/events/sites',    [EventController::class, 'sites']);    // antes del wildcard {event}
    Route::get('/events/bitacora', [EventController::class, 'bitacora']); // antes del wildcard {event}
    Route::get('/events/bitacora-pdf', [EventController::class, 'bitacoraPdf']); // antes del wildcard {event}
    Route::get('/events/{event}/service-sheet', [EventController::class, 'serviceSheet']);
    // Exportación en ZIP de hojas de servicio (segundo plano) — antes del wildcard {event}
    Route::post('/events/service-sheets',                 [ServiceSheetExportController::class, 'store']);
    Route::get('/events/service-sheets/{serviceSheetExport}',          [ServiceSheetExportController::class, 'show']);
    Route::get('/events/service-sheets/{serviceSheetExport}/download', [ServiceSheetExportController::class, 'download']);

    // Preferencias de UI por usuario (clave→JSON): p. ej. columnas del reporte de eventos
    // Secciones visibles de los reportes-tablero por rol/usuario (config)
    // Respaldos portables de toda la instalación (superadmin)
    Route::get('/snapshots',                    [SnapshotController::class, 'index']);
    Route::post('/snapshots',                   [SnapshotController::class, 'store']);
    Route::post('/snapshots/upload',            [SnapshotController::class, 'upload']);
    Route::get('/snapshots/{name}/download-link', [SnapshotController::class, 'downloadLink']);
    Route::post('/snapshots/{name}/import',     [SnapshotController::class, 'import']);
    Route::delete('/snapshots/{name}',          [SnapshotController::class, 'destroy']);

    Route::get('/report-sections/catalog',                    [ReportSectionController::class, 'catalog']);
    Route::get('/report-sections/{scopeType}/{scopeId}',      [ReportSectionController::class, 'show'])->whereNumber('scopeId');
    Route::put('/report-sections/{scopeType}/{scopeId}',      [ReportSectionController::class, 'update'])->whereNumber('scopeId');

    Route::get('/me/preferences/{key}',   [UserPreferenceController::class, 'show']);
    Route::put('/me/preferences/{key}',   [UserPreferenceController::class, 'update']);
    Route::get('/events/sync-bundle',     [EventController::class, 'syncBundle']);  // antes del wildcard {event}
    Route::get('/events/sla-context',     [EventController::class, 'slaContext']);  // antes del wildcard {event}
    Route::get('/events/devices',         [EventController::class, 'deviceOptions']); // antes del wildcard {event}
    Route::get('/events/device-filters',  [EventController::class, 'deviceFilterOptions']); // antes del wildcard {event}
    Route::get('/events/directory-fields', [EventController::class, 'directoryFields']); // antes del wildcard {event}
    Route::post('/events/mass-group',     [EventMassController::class, 'group']);   // antes del wildcard {event}
    Route::post('/events',                [EventController::class, 'store']);
    Route::get('/events/{event}',         [EventController::class, 'show']);
    Route::put('/events/{event}',         [EventController::class, 'update']);
    Route::post('/events/{event}/status', [EventController::class, 'changeStatus']);
    Route::delete('/events/{event}/mass-group', [EventMassController::class, 'ungroup']); // sacar de la falla masiva
    Route::get('/events/{event}/assignable', [EventController::class, 'assignable']); // candidatos a asignación
    Route::post('/events/{event}/assign',  [EventController::class, 'assign']);       // asignar / reasignar / retirar
    Route::post('/events/{event}/diagnose', [EventController::class, 'diagnose']);
    Route::post('/events/{event}/ai-summary', [EventController::class, 'aiSummary']);    // diagnóstico de apoyo por IA (fotos + RAG)
    Route::post('/events/{event}/archive',  [EventController::class, 'archive']);   // archivar (fuera de interfaz/reportes)
    Route::post('/events/{event}/restore',  [EventController::class, 'restore']);   // restaurar

    // Conversación del evento (hilos anidados + @menciones)
    Route::get('/events/{event}/mentionable-users', [EventCommentController::class, 'mentionable']);
    Route::get('/events/{event}/comments',                   [EventCommentController::class, 'index']);
    Route::post('/events/{event}/comments',                  [EventCommentController::class, 'store']);
    Route::put('/events/{event}/comments/{comment}',         [EventCommentController::class, 'update']);
    Route::delete('/events/{event}/comments/{comment}',      [EventCommentController::class, 'destroy']);

    // Notificaciones in-app (centro / campanita)
    Route::get('/notifications',                 [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count',    [NotificationController::class, 'unreadCount']);
    Route::post('/notifications/read-all',       [NotificationController::class, 'markAllRead']);
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead']);

    // Preferencias de notificación por usuario (qué escenarios recibir).
    Route::get('/me/notification-preferences',  [NotificationPreferenceController::class, 'index']);
    Route::put('/me/notification-preferences',  [NotificationPreferenceController::class, 'update']);

    // Chat interno (conversaciones 1-a-1 y grupos) — el alcance por cliente lo cuida ChatScope.
    Route::middleware('permission:chat.use')->group(function () {
        // Autorización de canales privados de Reverb. Va aquí (y no en bootstrap/app.php)
        // para que use el guard sanctum del API en vez del guard web.
        Route::post('/broadcasting/auth', fn (Request $request) => Broadcast::auth($request));

        // Estáticas ANTES de /conversations/{conversation} para que no las coma el binding.
        Route::get('/conversations/contacts',     [ConversationController::class, 'contacts']);
        Route::get('/conversations/unread-count', [ConversationController::class, 'unreadTotal']);

        Route::get('/conversations',                [ConversationController::class, 'index']);
        Route::post('/conversations',               [ConversationController::class, 'store']);
        Route::get('/conversations/{conversation}', [ConversationController::class, 'show']);
        Route::patch('/conversations/{conversation}', [ConversationController::class, 'update']);
        Route::post('/conversations/{conversation}/participants', [ConversationController::class, 'addParticipants']);
        Route::delete('/conversations/{conversation}/participants/{userId}', [ConversationController::class, 'removeParticipant']);
        Route::post('/conversations/{conversation}/read',   [ConversationController::class, 'read']);
        Route::post('/conversations/{conversation}/typing', [ConversationController::class, 'typing']);
        Route::post('/conversations/{conversation}/mute',   [ConversationController::class, 'mute']);
        Route::delete('/conversations/{conversation}/mute', [ConversationController::class, 'unmute']);
        Route::post('/conversations/{conversation}/clear',  [ConversationController::class, 'clear']);

        // Fase 3 — integración bidireccional con la operación.
        Route::get('/conversations/{conversation}/links',   [ConversationLinkController::class, 'index']);
        Route::post('/conversations/{conversation}/link',   [ConversationLinkController::class, 'store']);
        Route::delete('/conversations/{conversation}/links/{link}', [ConversationLinkController::class, 'destroy']);
        Route::post('/conversations/{conversation}/events', [ConversationLinkController::class, 'storeEvent']);
        // Chat del evento (obtener o crear). Va aquí para que herede permission:chat.use.
        Route::get('/events/{event}/conversation',          [ConversationLinkController::class, 'forEvent']);
        Route::get('/maintenances/{maintenance}/conversation', [ConversationLinkController::class, 'forMaintenance']);

        // Push (fase 2): alta/baja del token del dispositivo.
        Route::post('/device-tokens',   [DeviceTokenController::class, 'store']);
        Route::delete('/device-tokens', [DeviceTokenController::class, 'destroy']);
        Route::get('/push/web-key',     [DeviceTokenController::class, 'webKey']);

        // Búsqueda de texto en el hilo. Ruta estática ANTES del index para no chocar.
        Route::get('/conversations/{conversation}/messages/search', [MessageController::class, 'search']);
        Route::get('/conversations/{conversation}/messages',  [MessageController::class, 'index']);
        Route::post('/conversations/{conversation}/messages', [MessageController::class, 'store']);
        Route::delete('/messages/{message}',                  [MessageController::class, 'destroy']);
    });

    // Vista consolidada de mantenimientos (scope por rol)
    Route::get('/my-maintenances',          [MaintenanceController::class, 'myMaintenances']);
    Route::post('/my-maintenances',         [MaintenanceController::class, 'quickCreate']);

    // Reporte EJECUTIVO por sitio (mantenimiento + eventos en un solo entregable)
    Route::get('/reports/executive/sites',    [ExecutiveReportController::class, 'sites']);
    Route::get('/reports/executive/options',  [ExecutiveReportController::class, 'options']);
    Route::get('/reports/executive/preview',  [ExecutiveReportController::class, 'preview']);
    Route::get('/reports/executive/pdf',      [ExecutiveReportController::class, 'pdf']);
    // Reporte CLSS: lo que reportan los paneles de Honeywell, leído del tablero CLSS (permiso reports.clss).
    Route::get('/reports/clss/estado',          [ClssReportController::class, 'estado']);
    Route::get('/reports/clss/pruebas',         [ClssReportController::class, 'pruebas']);
    Route::get('/reports/clss/pruebas/detalle', [ClssReportController::class, 'pruebasDetalle']);
    Route::get('/reports/clss/eventos',         [ClssReportController::class, 'eventos']);
    Route::get('/reports/clss/eventos/detalle', [ClssReportController::class, 'eventosDetalle']);
    Route::get('/reports/clss/export',          [ClssReportController::class, 'export']);
    // Análisis de personal (reporte interno de gestión, permiso propio).
    Route::get('/reports/personnel',     [PersonnelReportController::class, 'show']);
    Route::get('/reports/personnel/pdf', [PersonnelReportController::class, 'pdf']);

    // Plantillas de exportación de los reportes-tablero (por usuario: qué bloques y
    // qué firma). El permiso lo pone el reporte al que pertenecen.
    Route::get('/report-templates',                 [ReportExportTemplateController::class, 'index']);
    Route::post('/report-templates',                [ReportExportTemplateController::class, 'store']);
    Route::put('/report-templates/{reportExportTemplate}',    [ReportExportTemplateController::class, 'update']);
    Route::delete('/report-templates/{reportExportTemplate}', [ReportExportTemplateController::class, 'destroy']);

    Route::post('/reports/executive/templates', [ExecutiveReportController::class, 'storeTemplate']);
    Route::delete('/reports/executive/templates/{template}', [ExecutiveReportController::class, 'destroyTemplate']);

    // Reporte GLOBAL de mantenimientos (uso interno) — rutas estáticas ANTES del wildcard {maintenance}
    Route::get('/maintenances/report',        [MaintenanceReportController::class, 'show']);
    Route::get('/maintenances/report/list',   [MaintenanceReportController::class, 'reportList']);
    Route::get('/maintenances/report/export', [MaintenanceReportController::class, 'export']);
    Route::get('/maintenances/report/pdf',    [MaintenanceReportController::class, 'reportPdf']);

    Route::get('/maintenances/{maintenance}', [MaintenanceController::class, 'show']);
    Route::post('/maintenances/{maintenance}/archive', [MaintenanceController::class, 'archive']); // archivar (fuera de listas)
    Route::post('/maintenances/{maintenance}/restore', [MaintenanceController::class, 'restore']);
    Route::get('/maintenances/{maintenance}/frequencies',      [MaintenanceController::class, 'frequencies']);
    Route::post('/maintenances/{maintenance}/frequencies/sync', [MaintenanceController::class, 'syncFrequencies']);
    Route::get('/maintenances/{maintenance}/contract-files',                 [MaintenanceController::class, 'contractFiles']);
    Route::post('/maintenances/{maintenance}/contract-files',                [MaintenanceController::class, 'uploadContractFiles']);
    Route::delete('/maintenances/{maintenance}/contract-files/{file}',       [MaintenanceController::class, 'deleteContractFile']);

    // Programación de dispositivos por mantenimiento
    Route::get('/maintenances/{maintenance}/device-schedules',               [DeviceScheduleController::class, 'index']);
    Route::post('/maintenances/{maintenance}/device-schedules',              [DeviceScheduleController::class, 'store']);
    Route::put('/maintenances/{maintenance}/device-schedules/{schedule}',    [DeviceScheduleController::class, 'update']);
    Route::delete('/maintenances/{maintenance}/device-schedules/{schedule}', [DeviceScheduleController::class, 'destroy']);

    // Actividades de mantenimiento
    Route::get('/maintenances/{maintenance}/dashboard',          [MaintenanceDashboardController::class, 'show']);
    Route::get('/maintenances/{maintenance}/contract-dashboard', [MaintenanceDashboardController::class, 'contractDashboard']);
    // Plan de acción (restringido a maintenances.action-plan)
    Route::get('/maintenances/{maintenance}/action-plan',        [MaintenanceActionPlanController::class, 'show']);
    Route::get('/maintenances/{maintenance}/action-plan/agenda-options', [MaintenanceActionPlanController::class, 'agendaOptions']);
    Route::put('/maintenances/{maintenance}/action-plan/rules',   [MaintenanceActionPlanController::class, 'saveRules']);
    Route::get('/maintenances/{maintenance}/action-plan/agenda', [MaintenanceActionPlanController::class, 'agenda']);
    Route::post('/maintenances/{maintenance}/action-plan/agenda',[MaintenanceActionPlanController::class, 'applyAgenda']);
    Route::get('/maintenances/{maintenance}/activity-types',   [MaintenanceActivityController::class, 'activityTypes']);
    Route::get('/maintenances/{maintenance}/activity-devices', [MaintenanceActivityController::class, 'devices']);
    Route::get('/maintenances/{maintenance}/activity-counts',  [MaintenanceActivityController::class, 'activityCounts']);
    Route::get('/maintenances/{maintenance}/floor-plans',      [MaintenanceActivityController::class, 'floorPlans']);
    Route::get('/maintenances/{maintenance}/log',              [MaintenanceActivityController::class, 'log']);
    Route::get('/maintenances/{maintenance}/log-pdf', [MaintenanceActivityController::class, 'logPdf']);
    Route::get('/maintenances/{maintenance}/activities/export', [MaintenanceActivityController::class, 'export']);
    Route::get('/maintenances/{maintenance}/activities/{activity}',       [MaintenanceActivityController::class, 'show']);
    Route::post('/maintenances/{maintenance}/activities/{activity}/retype', [MaintenanceActivityController::class, 'retype']);
    Route::get('/maintenances/{maintenance}/activities/{activity}/transfer-options', [MaintenanceActivityController::class, 'transferOptions']);
    Route::post('/maintenances/{maintenance}/activities/{activity}/transfer-to-event', [MaintenanceActivityController::class, 'transferToEvent']);
    Route::post('/maintenances/{maintenance}/activities',                [MaintenanceActivityController::class, 'store']);
    Route::put('/maintenances/{maintenance}/activities/{activity}',     [MaintenanceActivityController::class, 'update']);
    Route::delete('/maintenances/{maintenance}/activities/{activity}',  [MaintenanceActivityController::class, 'destroy']);
    Route::get('/maintenances/{maintenance}/devices/{device}/activities', [MaintenanceActivityController::class, 'deviceActivities']);

    // Mantenimientos de sitio
    Route::prefix('/clients/{client}/sites/{site}/maintenances')->group(function () {
        Route::get('/',                    [MaintenanceController::class, 'index']);
        Route::get('/available-systems',   [MaintenanceController::class, 'availableSystems']);
        Route::post('/',                   [MaintenanceController::class, 'store']);
        Route::put('/{maintenance}',       [MaintenanceController::class, 'update']);

        // Ingenieros asignados al mantenimiento
        Route::get('/{maintenance}/engineers',            [MaintenanceController::class, 'engineerIndex']);
        Route::get('/{maintenance}/engineers/candidates', [MaintenanceController::class, 'engineerCandidates']);
        Route::post('/{maintenance}/engineers',           [MaintenanceController::class, 'engineerStore']);
        Route::delete('/{maintenance}/engineers/{user}',  [MaintenanceController::class, 'engineerDestroy']);
    });

    // Administradores de sitio
    Route::get('/clients/{client}/sites/{site}/admins', [SiteUserController::class, 'index']);
    Route::get('/clients/{client}/sites/{site}/admins/candidates', [SiteUserController::class, 'candidates']);
    Route::post('/clients/{client}/sites/{site}/admins', [SiteUserController::class, 'store']);
    Route::delete('/clients/{client}/sites/{site}/admins/{user}', [SiteUserController::class, 'destroy']);

    // Ingenieros que atienden el sitio
    Route::get('/clients/{client}/sites/{site}/engineers', [SiteEngineerController::class, 'index']);
    Route::get('/clients/{client}/sites/{site}/engineers/candidates', [SiteEngineerController::class, 'candidates']);
    Route::post('/clients/{client}/sites/{site}/engineers', [SiteEngineerController::class, 'store']);
    Route::delete('/clients/{client}/sites/{site}/engineers/{user}', [SiteEngineerController::class, 'destroy']);

    // Almacenamiento (Google Drive como motor; permisos y bitácora aquí). Ver StorageController.
    Route::prefix('/storage')->group(function () {
        Route::get('/home',                          [StorageController::class, 'home']);
        Route::get('/search',                        [StorageController::class, 'search']);
        Route::get('/destinations',                  [StorageController::class, 'destinations']);
        Route::get('/trash',                         [StorageController::class, 'trashIndex']);
        Route::get('/clients/{client}/folder',       [StorageController::class, 'clientFolder']);
        Route::get('/sites/{site}/folder',           [StorageController::class, 'siteFolder']);
        Route::get('/folders/{folder}',              [StorageController::class, 'folder']);
        Route::post('/folders',                      [StorageController::class, 'storeFolder']);
        Route::post('/folders/{folder}/uploads',     [StorageController::class, 'startUpload']);
        Route::post('/files/{file}/complete',        [StorageController::class, 'completeUpload']);
        Route::post('/files/{file}/cancel',          [StorageController::class, 'cancelUpload']);
        Route::get('/files/{file}/link',             [StorageController::class, 'link']);
        Route::delete('/shares/{share}',             [StorageController::class, 'unshare']);
        Route::patch('/{type}/{id}/rename',          [StorageController::class, 'rename'])->whereIn('type', ['folder', 'file'])->whereNumber('id');
        Route::post('/{type}/{id}/move',             [StorageController::class, 'move'])->whereIn('type', ['folder', 'file'])->whereNumber('id');
        Route::get('/{type}/{id}/shares',            [StorageController::class, 'shares'])->whereIn('type', ['folder', 'file'])->whereNumber('id');
        Route::get('/{type}/{id}/share-candidates',  [StorageController::class, 'shareCandidates'])->whereIn('type', ['folder', 'file'])->whereNumber('id');
        Route::post('/{type}/{id}/shares',           [StorageController::class, 'share'])->whereIn('type', ['folder', 'file'])->whereNumber('id');
        Route::post('/{type}/{id}/trash',            [StorageController::class, 'trash'])->whereIn('type', ['folder', 'file'])->whereNumber('id');
        Route::post('/{type}/{id}/restore',          [StorageController::class, 'restore'])->whereIn('type', ['folder', 'file'])->whereNumber('id');
        Route::get('/{type}/{id}/activity',          [StorageController::class, 'activity'])->whereIn('type', ['folder', 'file'])->whereNumber('id');
    });
});

/*
|--------------------------------------------------------------------------
| API pública versionada (v1) — para fronts de terceros
|--------------------------------------------------------------------------
| Fachada estable sobre los controladores existentes: las llaves de API actúan
| como el usuario que las creó, así que heredan su alcance de datos y permisos.
| Los endpoints mutadores exigen una llave con scope de escritura (RequireWriteScope).
| Documentado en la app: Desarrolladores → APIs.
*/
Route::prefix('v1')->middleware('auth:sanctum')->group(function () {
    // Identidad y alcance del token actual
    Route::get('/me', [AuthController::class, 'me']);

    // Clientes y sitios (lectura, scopeada por rol del usuario)
    Route::get('/clients',                        [ClientController::class, 'index']);
    Route::get('/clients/{client}',               [ClientController::class, 'show']);
    Route::get('/clients/{client}/sites',         [SiteController::class, 'index']);
    Route::get('/clients/{client}/sites/{site}',  [SiteController::class, 'show']);
    Route::get('/clients/{client}/sites/{site}/maintenances', [MaintenanceController::class, 'index']);

    // Catálogos activos (industrias, tipos de sitio, sistemas, etc.)
    Route::get('/catalogs/active/{type}', [CatalogController::class, 'active']);

    // Mantenimientos (vista consolidada scopeada) + sub-recursos por mantenimiento
    Route::get('/maintenances',                                  [MaintenanceController::class, 'myMaintenances']);
    Route::get('/maintenances/{maintenance}',                    [MaintenanceController::class, 'show']);
    Route::get('/maintenances/{maintenance}/activity-devices',   [MaintenanceActivityController::class, 'devices']);
    Route::get('/maintenances/{maintenance}/activity-types',     [MaintenanceActivityController::class, 'activityTypes']);
    Route::get('/maintenances/{maintenance}/activity-counts',    [MaintenanceActivityController::class, 'activityCounts']);
    Route::get('/maintenances/{maintenance}/log',                [MaintenanceActivityController::class, 'log']);
    Route::get('/maintenances/{maintenance}/activities/export',  [MaintenanceActivityController::class, 'export']);
    Route::get('/maintenances/{maintenance}/activities/{activity}', [MaintenanceActivityController::class, 'show']);
    Route::get('/maintenances/{maintenance}/dashboard',          [MaintenanceDashboardController::class, 'show']);
    Route::get('/maintenances/{maintenance}/contract-dashboard', [MaintenanceDashboardController::class, 'contractDashboard']);
    Route::get('/maintenances/{maintenance}/devices/{device}/activities', [MaintenanceActivityController::class, 'deviceActivities']);

    // Sincronización (solo lectura) para otros sistemas de Siccob: todo lo del alcance de la llave, plano y
    // con `updated_since`. Ver SyncController (incluye dispositivos, recortados por sitio del usuario).
    Route::prefix('sync')->group(function () {
        Route::get('/sites',        [SyncController::class, 'sites']);
        Route::get('/devices',      [SyncController::class, 'devices']);
        Route::get('/maintenances', [SyncController::class, 'maintenances']);
        Route::get('/activities',   [SyncController::class, 'activities']);
        Route::get('/events',       [SyncController::class, 'events']);
    });

    // Escritura: requiere una llave con scope de escritura Y el permiso del usuario.
    Route::middleware(RequireWriteScope::class)->group(function () {
        Route::post('/clients/{client}/sites/{site}/maintenances',              [MaintenanceController::class, 'store']);
        Route::put('/clients/{client}/sites/{site}/maintenances/{maintenance}', [MaintenanceController::class, 'update']);
        Route::post('/maintenances/{maintenance}/activities',                   [MaintenanceActivityController::class, 'store']);
        Route::put('/maintenances/{maintenance}/activities/{activity}',         [MaintenanceActivityController::class, 'update']);
    });
});
