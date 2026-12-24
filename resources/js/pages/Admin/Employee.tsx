import { toastErrors } from '@/components/app-toaster';
import AttestationForm from '@/components/attestations/AttestationForm';
import AttestationList from '@/components/attestations/AttestationList';
import { Attestation, TypeOption } from '@/components/attestations/attestations';
import { confirmAction } from '@/components/confirm-dialog';
import DelegationPanel, { Delegation } from '@/components/DelegationPanel';
import { CaseList, CaseSummary, DueText } from '@/components/discipline/discipline';
import EditUtilisateurModal from '@/components/EditUtilisateurModal';
import { CareerChange } from '@/components/employees/career';
import CareerChangeForm from '@/components/employees/CareerChangeForm';
import CareerHistory from '@/components/employees/CareerHistory';
import ContractForm from '@/components/employees/ContractForm';
import ContractList from '@/components/employees/ContractList';
import { alertText, Contract, ContractAlert, ContractOptions } from '@/components/employees/contracts';
import DocumentFolder, { CategoryOption, FolderDocument } from '@/components/employees/DocumentFolder';
import { EmployeeProfile, formatDate } from '@/components/employees/personal-data';
import PersonalDataForm from '@/components/employees/PersonalDataForm';
import PersonalDataView from '@/components/employees/PersonalDataView';
import { Handover } from '@/components/equipment/equipment';
import EquipmentPanel from '@/components/equipment/EquipmentPanel';
import { EmployeeHealth } from '@/components/health/health';
import ChecklistTasks from '@/components/lifecycle/ChecklistView';
import DeparturePanel, { DepartureHints } from '@/components/lifecycle/DeparturePanel';
import { Checklist, Departure, Option as KindOption, ReasonOption } from '@/components/lifecycle/lifecycle';
import { Benefit, BenefitList, Loan, LoanList } from '@/components/pay/pay';
import { OwnSkill, OwnTraining } from '@/components/training/training';
import { SkillList, TrainingList } from '@/components/training/TrainingHistory';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { User } from '@/components/users/columns';
import { Option } from '@/components/users/EmployeeRecordFields';
import AppLayout from '@/layouts/app-layout';
import { t } from '@/lib/i18n';
import { canManageAccount, ROLE_LABELS, RoleOption, usePermissions } from '@/lib/roles';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    ClipboardList,
    Download,
    FileBadge,
    FileSignature,
    FolderOpen,
    GraduationCap,
    HeartHandshake,
    HeartPulse,
    Laptop,
    Lock,
    LogOut,
    Pencil,
    Plus,
    Scale,
    Trash2,
    TrendingUp,
    UserCheck,
} from 'lucide-react';
import { FormEvent, useState } from 'react';

interface EmployeeProps {
    employee: User;
    profile: EmployeeProfile | null;
    /** Labels of the essential fields (CIN, CNSS, RIB…) still empty. */
    missing: string[];
    departments: Option[];
    managers: Option[];
    /** Roles the signed-in user may give. */
    roles: RoleOption[];
    /** The document folder (contract, CIN copy, diplomas…). */
    documents: FolderDocument[];
    documentCategories: CategoryOption[];
    /** Tags already used in the company. */
    documentTags: string[];
    documentMaxKb: number;
    /** Contract history, newest first, and what HR must act on soon. */
    contracts: Contract[];
    contractAlerts: ContractAlert[];
    contractOptions: ContractOptions;
    /** Promotions, raises and transfers, newest first. */
    careerChanges: CareerChange[];
    careerKinds: { value: string; label: string }[];
    /** A review recommendation to apply (from Campagnes d'entretiens → Appliquer). */
    recommendation: { review_id: number; kind: string; job_title: string | null; gross_salary: number | null; notes: string } | null;
    attestations: Attestation[];
    attestationTypes: TypeOption[];
    /** Sick leave this year: working days off, calendar days (CNSS), number of stops. */
    sickDays: { year: number; working: number; calendar: number; count: number };
    /** Manages a team: HR can delegate their approvals. */
    isManager: boolean;
    delegations: Delegation[];
    nextLeave: { start: string; end: string } | null;
    /** Their work team today and the cycle it follows (7.10). */
    workTeam: { id: number; name: string; cycle: string | null } | null;
    /** Arrival / departure checklists (7.1a), the departure and its settlement (7.1b). */
    checklists: Checklist[];
    checklistKinds: KindOption[];
    departure: Departure | null;
    departureReasons: ReasonOption[];
    departureHints: DepartureHints;
    /** Training sessions and skills (7.2). */
    trainings: OwnTraining[];
    skills: OwnSkill[];
    /** Equipment handed to them (7.6). */
    equipment: Handover[];
    /** Retirement and health plans (7.8), loans and advances (7.9). */
    benefits: Benefit[];
    loans: Loan[];
    /** Admin and RH only, never about themselves: disciplinary cases (7.5), occupational health (7.7). */
    disciplinaryCases: CaseSummary[] | null;
    health: EmployeeHealth | null;
}

function Row({ label, children }: { label: string; children: React.ReactNode }) {
    return (
        <div className="grid gap-1 py-2 text-sm sm:grid-cols-3">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="sm:col-span-2">{children || <span className="text-muted-foreground">—</span>}</dd>
        </div>
    );
}

/** One employee's file for HR: record (edited in the usual modal) and personal data. */
export default function Employee({
    employee,
    profile,
    missing,
    departments,
    managers,
    roles,
    documents,
    documentCategories,
    documentTags,
    documentMaxKb,
    contracts,
    contractAlerts,
    contractOptions,
    careerChanges,
    careerKinds,
    recommendation,
    attestations,
    attestationTypes,
    sickDays,
    isManager,
    delegations,
    nextLeave,
    workTeam,
    checklists,
    checklistKinds,
    departure,
    departureReasons,
    departureHints,
    trainings,
    skills,
    equipment,
    benefits,
    loans,
    disciplinaryCases,
    health,
}: EmployeeProps) {
    const [editOpen, setEditOpen] = useState(false);
    const can = usePermissions();
    const { auth } = usePage<SharedData>().props;
    // Paie only reads; nobody edits their own personal data (another HR person does).
    const isSelf = auth.user.id === employee.id;
    const canEditData = can.manage_hr && !isSelf;
    // null: no form open; 'new': adding; a contract: editing it.
    const [contractForm, setContractForm] = useState<Contract | 'new' | null>(null);
    // Opened straight away when coming to apply a review recommendation.
    const [careerFormOpen, setCareerFormOpen] = useState(recommendation !== null);
    // As on the server: the latest contract that has started, else the next one.
    const today = new Date().toLocaleDateString('sv-SE');
    const currentContract = contracts.find((c) => c.start_date <= today) ?? contracts.at(-1) ?? null;

    const deleteCareerChange = async (change: CareerChange) => {
        const ok = await confirmAction({
            title: t('Supprimer ce changement ?'),
            description: t(
                ":p0 du :p1. À utiliser pour une erreur de saisie : le poste, le département, la catégorie et le salaire d'avant sont rétablis.",
                { p0: change.kind_label, p1: formatDate(change.effective_date) },
            ),
            confirmLabel: t('Supprimer'),
            destructive: true,
        });
        if (ok) router.delete(`/admin/career-changes/${change.id}`, { preserveScroll: true, onError: toastErrors });
    };

    const deleteContract = async (contract: Contract) => {
        const ok = await confirmAction({
            title: t('Supprimer ce contrat ?'),
            description: t(":p0 du :p1. À utiliser pour une erreur de saisie : l'historique des contrats sert aux attestations.", {
                p0: contract.type_label,
                p1: formatDate(contract.start_date),
            }),
            confirmLabel: t('Supprimer'),
            destructive: true,
        });
        if (ok) router.delete(`/admin/contracts/${contract.id}`, { preserveScroll: true, onError: toastErrors });
    };

    const deleteChecklist = async (checklist: Checklist) => {
        const ok = await confirmAction({
            title: t('Supprimer cette liste ?'),
            description: t('Liste « :kind » du :date et toutes ses tâches.', {
                kind: t(checklist.kind_label),
                date: formatDate(checklist.reference_date),
            }),
            confirmLabel: t('Supprimer'),
            destructive: true,
        });
        if (ok) router.delete(`/admin/checklists/${checklist.id}`, { preserveScroll: true, onError: toastErrors });
    };

    const breadcrumbs: BreadcrumbItem[] = [
        { title: t('Tableau de bord'), href: '/dashboard' },
        { title: t('Gestion des employés'), href: '/admin/users' },
        { title: employee.name, href: `/admin/users/${employee.id}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={t('Fiche de :p0', { p0: employee.name })} />
            <div className="container mx-auto max-w-4xl space-y-6 px-4 py-10">
                <Link href="/admin/users" className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1 text-sm">
                    <ArrowLeft className="h-4 w-4" /> {t('Tous les employés')}
                </Link>

                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold">{employee.name}</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {[employee.job_title, employee.department?.name, employee.matricule && `Matricule ${employee.matricule}`]
                                .filter(Boolean)
                                .join(' · ') || t('Dossier à compléter')}
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {can.manage_hr && !isSelf && (
                            <Button variant="outline" size="sm" asChild>
                                <a
                                    href={`/admin/users/${employee.id}/data-export`}
                                    title={t("Droit d'accès (loi 09-08) : toutes ses données et ses documents")}
                                >
                                    <Download className="me-2 h-4 w-4" /> {t('Exporter ses données')}
                                </a>
                            </Button>
                        )}
                        {employee.deactivated_at ? (
                            <Badge variant="secondary">
                                {t('Désactivé le')} {formatDate(employee.deactivated_at)}
                            </Badge>
                        ) : (
                            <Badge variant="outline" className="border-green-600 text-green-700 dark:text-green-400">
                                {t('Actif')}
                            </Badge>
                        )}
                    </div>
                </div>

                <Card>
                    <CardHeader className="flex flex-row items-start justify-between gap-4">
                        <div className="space-y-1.5">
                            <CardTitle>{t('Dossier employé')}</CardTitle>
                            <CardDescription>{t('Poste, rattachement et compte de connexion.')}</CardDescription>
                        </div>
                        {canManageAccount(can, employee.role) && (
                            <Button variant="outline" size="sm" onClick={() => setEditOpen(true)}>
                                <Pencil className="me-2 h-4 w-4" /> {t('Modifier')}
                            </Button>
                        )}
                    </CardHeader>
                    <CardContent>
                        <dl className="divide-y">
                            <Row label={t('E-mail professionnel')}>{employee.email}</Row>
                            <Row label={t('Matricule')}>{employee.matricule}</Row>
                            <Row label={t('Poste')}>{employee.job_title}</Row>
                            <Row label={t('Département')}>{employee.department?.name}</Row>
                            {employee.site && <Row label={t('Site')}>{employee.site.name}</Row>}
                            <Row label={t('Responsable')}>{employee.manager?.name}</Row>
                            {workTeam && (
                                <Row label={t('Équipe de travail')}>
                                    <Link href={`/planning?equipe=${workTeam.id}`} className="underline">
                                        {[workTeam.name, workTeam.cycle].filter(Boolean).join(' · ')}
                                    </Link>
                                </Row>
                            )}
                            <Row label={t("Date d'embauche")}>{formatDate(employee.hire_date)}</Row>
                            <Row label={t('Rôle')}>{ROLE_LABELS[employee.role]}</Row>
                            <Row label={t('Congé maladie :p0', { p0: sickDays.year })}>
                                {sickDays.count > 0
                                    ? t(':p0 arrêt:p1 · :p2 jour:p3 ouvré:p4 (:p5 calendaires)', {
                                          p0: sickDays.count,
                                          p1: sickDays.count > 1 ? 's' : '',
                                          p2: String(sickDays.working).replace('.', ','),
                                          p3: sickDays.working > 1 ? 's' : '',
                                          p4: sickDays.working > 1 ? 's' : '',
                                          p5: sickDays.calendar,
                                      })
                                    : t('Aucun arrêt')}
                            </Row>
                        </dl>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-start justify-between gap-4">
                        <div className="space-y-1.5">
                            <CardTitle className="flex items-center gap-2">
                                <FileSignature className="h-4 w-4" /> {t('Contrats')}
                            </CardTitle>
                            <CardDescription>
                                {t('Historique des contrats (CDD, renouvellement, CDI…), du plus récent au plus ancien.')}
                            </CardDescription>
                        </div>
                        {canEditData && contractForm === null && (
                            <Button variant="outline" size="sm" onClick={() => setContractForm('new')}>
                                <Plus className="me-2 h-4 w-4" /> {t('Nouveau contrat')}
                            </Button>
                        )}
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {contractAlerts.map((alert) => (
                            <div
                                key={alert.kind}
                                role="status"
                                className="flex items-start gap-3 rounded-md border border-orange-200 bg-orange-50 px-4 py-3 text-sm text-orange-800 dark:border-orange-900 dark:bg-orange-950 dark:text-orange-300"
                            >
                                <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                                <p>{alertText(alert)}.</p>
                            </div>
                        ))}
                        {contractForm !== null && (
                            <ContractForm
                                key={contractForm === 'new' ? 'new' : contractForm.id}
                                employeeId={employee.id}
                                contract={contractForm === 'new' ? null : contractForm}
                                options={contractOptions}
                                onDone={() => setContractForm(null)}
                            />
                        )}
                        <ContractList
                            contracts={contracts}
                            onEdit={canEditData ? setContractForm : undefined}
                            onDelete={canEditData ? deleteContract : undefined}
                        />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-start justify-between gap-4">
                        <div className="space-y-1.5">
                            <CardTitle className="flex items-center gap-2">
                                <TrendingUp className="h-4 w-4" /> {t('Évolution de carrière')}
                            </CardTitle>
                            <CardDescription>{t("Promotions, augmentations et mutations, de la plus récente à l'embauche.")}</CardDescription>
                        </div>
                        {canEditData && !careerFormOpen && (
                            <Button variant="outline" size="sm" onClick={() => setCareerFormOpen(true)}>
                                <Plus className="me-2 h-4 w-4" /> {t('Nouveau changement')}
                            </Button>
                        )}
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {careerFormOpen && (
                            <CareerChangeForm
                                employeeId={employee.id}
                                current={{
                                    jobTitle: employee.job_title ?? null,
                                    departmentId: employee.department_id ?? null,
                                    contract: currentContract,
                                }}
                                kinds={careerKinds}
                                categories={contractOptions.categories}
                                departments={departments}
                                onDone={() => setCareerFormOpen(false)}
                                initial={recommendation}
                            />
                        )}
                        <CareerHistory
                            changes={careerChanges}
                            hireDate={employee.hire_date}
                            onDelete={canEditData ? deleteCareerChange : undefined}
                        />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Lock className="h-4 w-4" /> {t('Données personnelles et administratives')}
                        </CardTitle>
                        <CardDescription>
                            {t(
                                "Visibles uniquement par les comptes Administrateur, RH et Paie, et par l'employé lui-même (en lecture seule). Utilisées pour la paie, la CNSS et les attestations.",
                            )}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-6">
                        {missing.length > 0 && (
                            <div
                                role="status"
                                className="flex items-start gap-3 rounded-md border border-orange-200 bg-orange-50 px-4 py-3 text-sm text-orange-800 dark:border-orange-900 dark:bg-orange-950 dark:text-orange-300"
                            >
                                <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                                <p>
                                    {t('À compléter pour la paie et les attestations :')} {missing.join(', ')}.
                                </p>
                            </div>
                        )}
                        {canEditData ? (
                            // Re-mounted after each save so the form starts from what was stored.
                            <PersonalDataForm key={profile?.updated_at ?? 'new'} employeeId={employee.id} profile={profile} />
                        ) : (
                            <>
                                <p className="text-muted-foreground text-sm">
                                    {isSelf
                                        ? t('Vos propres données sont modifiées par une autre personne du service RH.')
                                        : t('Lecture seule : seuls les comptes RH et Administrateur modifient ces données.')}
                                </p>
                                {profile && <PersonalDataView profile={profile} />}
                            </>
                        )}
                    </CardContent>
                </Card>

                {isManager && can.manage_hr && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <UserCheck className="h-4 w-4" /> {t('Délégation de validation')}
                            </CardTitle>
                            <CardDescription>
                                {employee.name}{' '}
                                {t("valide les demandes de son équipe. En cas d'absence, confiez cette validation à quelqu'un d'autre.")}
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <DelegationPanel
                                delegations={delegations}
                                options={managers.filter((m) => m.id !== employee.id)}
                                url={`/admin/users/${employee.id}/delegations`}
                                nextLeave={nextLeave}
                                whose={employee.name}
                            />
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <ClipboardList className="h-4 w-4" /> {t("Listes d'arrivée et de départ")}
                        </CardTitle>
                        <CardDescription>
                            {t(
                                'Tâches à faire par les RH, le responsable, l’employé ou une personne désignée (modèle dans « Arrivées et départs »).',
                            )}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-6">
                        {canEditData && <StartChecklist employeeId={employee.id} hireDate={employee.hire_date ?? null} kinds={checklistKinds} />}
                        {checklists.length === 0 && <p className="text-muted-foreground text-sm">{t('Aucune liste.')}</p>}
                        {checklists.map((checklist) => (
                            <div key={checklist.id} className="space-y-1">
                                <div className="flex flex-wrap items-baseline justify-between gap-2">
                                    <h3 className="text-sm font-semibold">
                                        {t(checklist.kind_label)} · {t(checklist.reference_label)} {formatDate(checklist.reference_date)}
                                    </h3>
                                    <span className="text-muted-foreground flex items-center gap-2 text-xs">
                                        {checklist.completed_at
                                            ? t('Terminée le :date', { date: formatDate(checklist.completed_at) })
                                            : t(':done / :total faites', { done: checklist.done, total: checklist.total })}
                                        {canEditData && (
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label={t('Supprimer la liste')}
                                                onClick={() => deleteChecklist(checklist)}
                                            >
                                                <Trash2 className="h-4 w-4" />
                                            </Button>
                                        )}
                                    </span>
                                </div>
                                <ChecklistTasks tasks={checklist.tasks} />
                            </div>
                        ))}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <LogOut className="h-4 w-4" /> {t('Départ')}
                        </CardTitle>
                        <CardDescription>
                            {t('Motif, préavis, dernier jour et solde de tout compte ; certificat de travail et reçu en PDF.')}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <DeparturePanel
                            employeeId={employee.id}
                            departure={departure}
                            reasons={departureReasons}
                            hints={departureHints}
                            canEdit={canManageAccount(can, employee.role) && !isSelf}
                        />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <HeartHandshake className="h-4 w-4" /> {t('Retraite, mutuelle et prêts')}
                        </CardTitle>
                        <CardDescription>{t('Ce que la paie retient chaque mois, en plus de la CNSS, de l’AMO et de l’impôt.')}</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <BenefitList benefits={benefits} />
                        <LoanList loans={loans} />
                        <div className="flex flex-wrap gap-2">
                            <Button variant="outline" size="sm" asChild>
                                <Link href="/admin/retraite-mutuelle">{t('Retraite et mutuelle')}</Link>
                            </Button>
                            <Button variant="outline" size="sm" asChild>
                                <Link href={canEditData && !employee.deactivated_at ? `/admin/prets?employe=${employee.id}` : '/admin/prets'}>
                                    {canEditData && !employee.deactivated_at ? t('Nouveau prêt ou avance') : t('Prêts et avances')}
                                </Link>
                            </Button>
                        </div>
                    </CardContent>
                </Card>

                <Card id="materiel">
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <Laptop className="h-4 w-4" /> {t('Matériel')}
                        </CardTitle>
                        <CardDescription>{t('Ce que l’entreprise lui a confié, à rendre au départ.')}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <EquipmentPanel employeeId={employee.id} handovers={equipment} canEdit={can.manage_hr} />
                    </CardContent>
                </Card>

                {health && <HealthCard employeeId={employee.id} health={health} />}

                {disciplinaryCases && (
                    <Card>
                        <CardHeader className="flex flex-row items-start justify-between gap-4">
                            <div className="space-y-1.5">
                                <CardTitle className="flex items-center gap-2">
                                    <Scale className="h-4 w-4" /> {t('Dossiers disciplinaires')}
                                </CardTitle>
                                <CardDescription>
                                    {t('Visibles par RH et l’Administrateur seulement : ni l’employé, ni son responsable, ni la Paie.')}
                                </CardDescription>
                            </div>
                            {!employee.deactivated_at && (
                                <Button variant="outline" size="sm" asChild>
                                    <Link href={`/admin/disciplinaire?employe=${employee.id}`}>
                                        <Plus className="me-2 h-4 w-4" /> {t('Ouvrir un dossier')}
                                    </Link>
                                </Button>
                            )}
                        </CardHeader>
                        <CardContent>
                            <CaseList cases={disciplinaryCases} empty={t('Aucun dossier.')} />
                        </CardContent>
                    </Card>
                )}

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <GraduationCap className="h-4 w-4" /> {t('Formations et compétences')}
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        <SkillList skills={skills} />
                        <TrainingList trainings={trainings} />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <FileBadge className="h-4 w-4" /> {t('Attestations')}
                        </CardTitle>
                        <CardDescription>{t('Attestations de travail et de salaire délivrées ou demandées.')}</CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-4">
                        {canEditData && (
                            <AttestationForm
                                url={`/admin/users/${employee.id}/attestations`}
                                types={attestationTypes}
                                submitLabel={t("Établir l'attestation")}
                                withNetSalary
                            />
                        )}
                        <AttestationList attestations={attestations} canRevoke={canEditData} />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2">
                            <FolderOpen className="h-4 w-4" /> {t('Dossier documents')}
                        </CardTitle>
                        <CardDescription>
                            {t("Contrat, copie CIN, diplômes… Fichiers privés : comptes Administrateur, RH et Paie, et l'employé (lecture seule).")}
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {can.manage_hr && isSelf && (
                            <p className="text-muted-foreground text-sm">
                                {t('Votre propre dossier est tenu par une autre personne du service RH.')}
                            </p>
                        )}
                        <DocumentFolder
                            documents={documents}
                            upload={
                                canEditData
                                    ? { employeeId: employee.id, categories: documentCategories, tags: documentTags, maxKb: documentMaxKb }
                                    : undefined
                            }
                        />
                    </CardContent>
                </Card>
            </div>

            {editOpen && (
                <EditUtilisateurModal
                    isOpen={editOpen}
                    onClose={() => setEditOpen(false)}
                    user={employee}
                    departments={departments}
                    managers={managers}
                    roles={roles}
                />
            )}
        </AppLayout>
    );
}

/** Next medical visit, the last ones, and accidents: the details are on « Santé au travail ». */
function HealthCard({ employeeId, health }: { employeeId: number; health: EmployeeHealth }) {
    return (
        <Card>
            <CardHeader className="flex flex-row items-start justify-between gap-4">
                <div className="space-y-1.5">
                    <CardTitle className="flex items-center gap-2">
                        <HeartPulse className="h-4 w-4" /> {t('Santé au travail')}
                    </CardTitle>
                    <CardDescription>{t('Visites médicales et accidents du travail. RH et Administrateur seulement.')}</CardDescription>
                </div>
                <Button variant="outline" size="sm" asChild>
                    <Link href={`/admin/sante-travail?employe=${employeeId}`}>{t('Gérer')}</Link>
                </Button>
            </CardHeader>
            <CardContent className="space-y-3 text-sm">
                <p>
                    <span className="font-medium">{t('Prochaine visite :')}</span>{' '}
                    {health.next ? (
                        <>
                            {t(health.next.kind_label)}{' '}
                            {health.next.planned_on ? (
                                t('Rendez-vous le :date', { date: formatDate(health.next.planned_on) }).toLowerCase()
                            ) : (
                                <DueText {...health.next} />
                            )}
                        </>
                    ) : (
                        <span className="text-muted-foreground">{t('inconnue, aucune visite enregistrée')}</span>
                    )}
                </p>
                {(health.visits.length > 0 || health.accidents.length > 0) && (
                    <ul className="divide-y">
                        {health.visits.map((visit) => (
                            <li key={`visit-${visit.id}`} className="flex flex-wrap justify-between gap-2 py-2">
                                <span>{t(visit.kind_label)}</span>
                                <span className="text-muted-foreground">
                                    {visit.done_on
                                        ? `${formatDate(visit.done_on)} · ${t(visit.result_label ?? '')}`
                                        : t('Rendez-vous le :date', { date: formatDate(visit.planned_on) })}
                                </span>
                            </li>
                        ))}
                        {health.accidents.map((accident) => (
                            <li key={`accident-${accident.id}`} className="flex flex-wrap justify-between gap-2 py-2">
                                <span>{t(accident.kind_label)}</span>
                                <span className={accident.pending > 0 ? 'text-orange-700 dark:text-orange-400' : 'text-muted-foreground'}>
                                    {formatDate(accident.occurred_on)}
                                    {accident.pending > 0 && ` · ${t('déclarations à faire')}`}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </CardContent>
        </Card>
    );
}

/** Starts an arrival or departure checklist from the company's template. */
function StartChecklist({ employeeId, hireDate, kinds }: { employeeId: number; hireDate: string | null; kinds: KindOption[] }) {
    const form = useForm({ kind: 'arrivee', reference_date: hireDate ?? '' });
    const { data, setData, errors, processing } = form;
    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.post(`/admin/users/${employeeId}/checklists`, { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="flex flex-wrap items-end gap-2">
            <div className="space-y-1">
                <Label htmlFor="checklist-kind">{t('Nouvelle liste')}</Label>
                <select
                    id="checklist-kind"
                    className="border-input bg-background h-9 rounded-md border px-2 text-sm"
                    value={data.kind}
                    onChange={(e) => {
                        setData('kind', e.target.value);
                        if (e.target.value === 'arrivee' && hireDate) setData((d) => ({ ...d, kind: 'arrivee', reference_date: hireDate }));
                    }}
                >
                    {kinds.map((kind) => (
                        <option key={kind.value} value={kind.value}>
                            {t(kind.label)}
                        </option>
                    ))}
                </select>
            </div>
            <div className="space-y-1">
                <Label htmlFor="checklist-date">{data.kind === 'arrivee' ? t("Date d'embauche") : t('Dernier jour')}</Label>
                <Input
                    id="checklist-date"
                    type="date"
                    value={data.reference_date}
                    onChange={(e) => setData('reference_date', e.target.value)}
                    required
                />
            </div>
            <Button type="submit" variant="outline" size="sm" disabled={processing}>
                <Plus className="me-2 h-4 w-4" /> {t('Créer la liste')}
            </Button>
            {(errors.kind || errors.reference_date) && (
                <p className="w-full text-sm text-red-700 dark:text-red-400">{errors.kind ?? errors.reference_date}</p>
            )}
        </form>
    );
}
