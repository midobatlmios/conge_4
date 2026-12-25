@php
    /** @var array<string, mixed> $data  PersonalDataExport::data() */
    // The export's keys have no accents, and the personal data keeps its column names.
    $words = [
        'gender' => 'Sexe', 'birth_date' => 'Date de naissance', 'birth_place' => 'Lieu de naissance', 'cin' => 'CIN', 'cnss_number' => 'N° CNSS', 'marital_status' => 'Situation familiale',
        'children_count' => 'Enfants à charge', 'address' => 'Adresse', 'city' => 'Ville', 'personal_phone' => 'Téléphone personnel', 'personal_email' => 'E-mail personnel', 'bank_name' => 'Banque', 'rib' => 'RIB',
        'emergency_contact_name' => 'Contact d\'urgence', 'emergency_contact_relation' => 'Lien avec le contact', 'emergency_contact_phone' => 'Téléphone du contact',
        'email' => 'E-mail', 'role' => 'Rôle', 'departement' => 'Département', 'date_embauche' => 'Date d\'embauche', 'cree_le' => 'Créé le', 'desactive_le' => 'Désactivé le', 'notice_acceptee_le' => 'Notice acceptée le',
        'categorie' => 'Catégorie', 'debut' => 'Début', 'fin_periode_essai' => 'Fin de la période d\'essai', 'arrivee' => 'Arrivée', 'depart' => 'Départ', 'annee' => 'Année', 'resultat' => 'Résultat', 'numero' => 'Numéro', 'motif_de_refus' => 'Motif de refus',
        'a' => 'À', 'telephone' => 'Téléphone', 'recue_le' => 'Reçue le', 'corrige' => 'Corrigé', 'employe' => 'Employé', 'duree' => 'Durée', 'demandee_le' => 'Demandée le', 'terminee_le' => 'Terminée le', 'taches' => 'Tâches', 'tache' => 'Tâche',
        'ajoute_le' => 'Ajouté le', 'etiquettes' => 'Étiquettes', 'remplacee_le' => 'Remplacée le', 'amenagements' => 'Aménagements', 'annulee_le' => 'Annulée le', 'apres' => 'Après', 'arret_au' => 'Arrêt au', 'arret_du' => 'Arrêt du', 'competence' => 'Compétence', 'date_effet' => 'Date d\'effet',
        'decidee_le' => 'Décidée le', 'declare_a_l_assureur_le' => 'Déclaré à l\'assureur le', 'delivree_le' => 'Délivrée le', 'depenses' => 'Dépenses', 'equipe' => 'Équipe', 'etat' => 'État', 'etat_au_retour' => 'État au retour',
        'evaluee_le' => 'Évaluée le', 'gueri_ou_consolide_le' => 'Guéri ou consolidé le', 'intitule' => 'Intitulé', 'jours_de_preavis' => 'Jours de préavis', 'lesions' => 'Lésions', 'materiel' => 'Matériel', 'montant_accepte' => 'Montant accepté',
        'numero_adherent' => 'Numéro d\'adhérent', 'poste_propose' => 'Poste proposé', 'regime' => 'Régime', 'reste_a_rembourser' => 'Reste à rembourser', 'revoquee_le' => 'Révoquée le', 'salaire_propose' => 'Salaire proposé', 'verse_le' => 'Versé le',
        'notifie_le' => 'Notifié le', 'a_ameliorer' => 'À améliorer', 'cv' => 'CV', 'gere_par' => 'Géré par', 'donnees_lues' => 'Données lues',
    ];
    $label = fn (string $key) => $words[$key] ?? ucfirst(str_replace('_', ' ', $key));
    // Nested lists on one line each; the payslip's detail is only in the JSON.
    $value = function ($v) use (&$value, $label): string {
        if (is_array($v) && $v !== []) {
            return collect($v)->map(fn ($item, $k) => (is_string($k) ? $label($k).' : ' : '').$value($item))->implode(array_is_list($v) ? "\n" : ', ');
        }
        return match (true) {
            $v === null, $v === '', $v === [] => '—',
            is_bool($v) => $v ? 'oui' : 'non',
            is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 => \Illuminate\Support\Carbon::parse($v)->format('d/m/Y'),
            is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}T[\d:+.Z-]+$/', $v) === 1 => \Illuminate\Support\Carbon::parse($v)->setTimezone(config('conge.reminders.timezone'))->format('d/m/Y H:i'),
            default => (string) $v,
        };
    };
    // Longer tables would make the file slow to build and to read.
    $limit = 60;
    $titles = ['bulletins_de_paie' => 'Bulletins de paie', 'demandes_de_conge' => 'Demandes de congé', 'logiciels_connectes' => 'Logiciels connectés', 'consultations' => 'Consultations et modifications par le service RH', 'arrivee_et_depart' => 'Arrivée et départ', 'depart' => 'Départ', 'notices_acceptees' => 'Notices acceptées', 'evolution_de_carriere' => 'Évolution de carrière', 'visites_medicales' => 'Visites médicales du travail', 'prets_et_avances' => 'Prêts et avances', 'equipes' => 'Équipes', 'competences' => 'Compétences', 'delegations' => 'Délégations', 'materiel' => 'Matériel remis'];
@endphp
@component('pdf.partials.letter', ['company' => $company, 'logo' => $logo, 'title' => 'Données personnelles'])
    <style>
        body { font-size: 8.5pt; line-height: 1.4; }
        h1 { margin: 18px 0 10px; font-size: 15pt; }
        h2 { font-size: 11pt; margin: 14px 0 4px; page-break-after: avoid; }
        .rows { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .rows th, .rows td { border: 1px solid #ddd; padding: 3px 5px; text-align: left; vertical-align: top; word-wrap: break-word; }
        .rows th { background: #f5f5f5; }
        .block { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        .block td { border: 1px solid #ddd; padding: 3px 5px; vertical-align: top; }
        .block td.label { width: 28%; background: #f5f5f5; }
    </style>
    <p class="small">
        {{ $data['compte']['nom'] }}. Export du {{ \Illuminate\Support\Carbon::parse($data['exporte_le'])->format('d/m/Y') }}, au titre du droit d'accès (loi n° 09-08, art. 7).
        Tout figure dans donnees.json ; les fichiers sont dans le dossier « documents ».
    </p>
    @foreach (['compte' => 'Compte et dossier', 'donnees_personnelles' => 'Données personnelles'] as $section => $title)
        <h2>{{ $title }}</h2>
        @if ($data[$section])
            <table class="block">
                @foreach ($data[$section] as $key => $v)
                    <tr><td class="label">{{ $label($key) }}</td><td>{!! nl2br(e($value($v))) !!}</td></tr>
                @endforeach
            </table>
        @else
            <p class="small">Aucune donnée enregistrée.</p>
        @endif
    @endforeach

    @foreach (collect($data)->except(['exporte_le', 'compte', 'donnees_personnelles']) as $section => $rows)
        <h2>{{ $titles[$section] ?? $label($section) }}</h2>
        @php
            $rows = collect($rows)->map(fn (array $row) => $section === 'bulletins_de_paie' ? \Illuminate\Support\Arr::except($row, 'detail') : $row);
            $shown = $rows->take($limit);
        @endphp
        @if ($rows->isEmpty())
            <p class="small">Aucun élément.</p>
        @elseif (count($rows->first()) > 7)
            {{-- Too many columns for the page: one block each. --}}
            @foreach ($shown as $row)
                <table class="block">
                    @foreach ($row as $key => $v)<tr><td class="label">{{ $label($key) }}</td><td>{!! nl2br(e($value($v))) !!}</td></tr>@endforeach
                </table>
            @endforeach
        @else
            <table class="rows">
                <tr>@foreach (array_keys($rows->first()) as $key)<th>{{ $label($key) }}</th>@endforeach</tr>
                @foreach ($shown as $row)
                    <tr>@foreach ($row as $v)<td>{!! nl2br(e($value($v))) !!}</td>@endforeach</tr>
                @endforeach
            </table>
        @endif
        @if ($rows->count() > $limit)
            <p class="small">{{ $limit }} premières lignes sur {{ $rows->count() }} : la liste complète est dans donnees.json.</p>
        @endif
    @endforeach
@endcomponent
