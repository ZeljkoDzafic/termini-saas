<?php

declare(strict_types=1);

namespace App\Filament\Practice\Resources\AuditLogs\Pages;

use App\Domain\Identity\CurrentUserContext;
use App\Filament\Practice\Resources\AuditLogs\AuditLogResource;
use App\Filament\Practice\Support\PracticeLang;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Filament\Resources\Pages\ListRecords;

class ListAuditLogs extends ListRecords
{
    protected static string $resource = AuditLogResource::class;

    public function getSubheading(): ?string
    {
        return PracticeLang::t('practice.audit.intro');
    }

    /**
     * Uvid u audit trag je i sam auditovan (SECURITY-PRIVACY.md: masovni upit).
     */
    public function mount(): void
    {
        parent::mount();

        app(AuditLogger::class)->record(new AuditEvent(
            action: 'audit.viewed',
            resourceType: 'access_audit_logs',
            resourceId: null,
            patientIdentityId: null,
            purpose: 'audit',
            consentGrantId: null,
            result: 'success',
            context: [],
            actorUserId: app(CurrentUserContext::class)->id(),
            actingOrganizationId: app(TenantContext::class)->id(),
        ));
    }
}
