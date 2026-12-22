<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\TaxReturn;
use XMLWriter;

/**
 * The yearly return of salaries as an XML file for Simpl-IR (EDI).
 *
 * BUILT FROM A TRANSCRIPT OF THE DGI'S SPECIFICATION V2.0 (JANUARY 2015), NOT
 * FROM THE CURRENT ONE (V5.1, not publicly found): element names and order
 * follow its example. Before the first real filing, check on the portal:
 *  - the codes (commune, rates, family situation: only "M" was documented),
 *  - "periode" (here: calendar days paid), "totalSommePayeRTS" (here: IR paid)
 *    and the "montant…" totals (here: gross paid per kind of staff),
 *  - professional expenses at the yearly ceiling: twelve rounded months may add up
 *    to a few centimes more (35 000,04),
 *  - the lists added since 2015 (exempt staff, CFC, doctoral students): absent.
 * An accepted file only becomes a draft on Simpl-IR, to validate and sign there.
 */
class TaxReturnXml
{
    private const FAMILY_CODES = ['celibataire' => 'C', 'marie' => 'M', 'divorce' => 'D', 'veuf' => 'V'];

    private XMLWriter $xml;

    /**
     * What the file cannot do without, still missing.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<string>
     */
    public function missing(TaxReturn $return, array $lines): array
    {
        $company = CompanySetting::current();
        $rates = collect($lines)->where('trainee', false)->pluck('expenses_rate')->unique()->sort();

        return array_keys(array_filter([
            'une paie validée' => $lines === [],
            'raison sociale' => blank($company->name),
            'identifiant fiscal de l’entreprise' => blank($company->if_number),
            'code commune' => blank($return->commune_code),
            ...$rates->mapWithKeys(fn (string $rate) => ["code du taux de frais professionnels {$rate} %" => blank($return->rate_codes[$rate] ?? null)])->all(),
        ]));
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, float>  $withheld  IR of each month, "01" to "12"
     */
    public function build(TaxReturn $return, array $lines, array $withheld): string
    {
        $company = CompanySetting::current();
        $staff = collect($lines)->where('trainee', false)->values();
        $trainees = collect($lines)->where('trainee', true)->values();
        $payments = collect($withheld)->filter(fn (float $ir, string $month) => $ir > 0 && filled($return->payments[$month]['paid_on'] ?? null));

        $this->xml = new XMLWriter;
        $this->xml->openMemory();
        $this->xml->setIndent(true);
        $this->xml->startDocument('1.0', 'UTF-8');
        $this->xml->startElement('TraitementEtSalaire');
        $this->xml->writeAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');

        $this->elements([
            'identifiantFiscal' => $company->if_number,
            'nom' => '',
            'prenom' => '',
            'raisonSociale' => $company->name,
            'exerciceFiscalDu' => "{$return->year}-01-01",
            'exerciceFiscalAu' => "{$return->year}-12-31",
            'annee' => $return->year,
            'commune' => ['code' => $return->commune_code],
            'adresse' => collect([$company->address, $company->city])->filter()->implode(', '),
            'numeroCIN' => '',
            'numeroCNSS' => $company->cnss_number,
            'numeroCE' => '',
            'numeroRC' => $company->rc,
            'identifiantTP' => $return->business_tax_id,
            'numeroFax' => '',
            'numeroTelephone' => $company->phone,
            'email' => $company->email,
            'effectifTotal' => collect($lines)->unique('user_id')->count(),
            'nbrPersoPermanent' => $staff->count(),
            'nbrPersoOccasionnel' => 0,
            'nbrStagiaires' => $trainees->count(),
            'totalMtRevenuBrutImposablePP' => $this->money($staff->sum('gross')),
            'totalMtRevenuNetImposablePP' => $this->money($staff->sum('taxable')),
            'totalMtTotalDeductionPP' => $this->money($staff->sum('deductions')),
            'totalMtIrPrelevePP' => $this->money($staff->sum('ir')),
            'totalMtBrutSommesPO' => $this->money(0),
            'totalIrPrelevePO' => $this->money(0),
            'totalMtBrutTraitSalaireSTG' => $this->money($trainees->sum('gross')),
            'totalMtBrutIndemnitesSTG' => $this->money($trainees->sum('exempt')),
            'totalMtRetenuesSTG' => $this->money($trainees->sum('deductions')),
            'totalMtRevenuNetImpSTG' => $this->money($trainees->sum('taxable')),
            'totalSommePayeRTS' => $this->money($payments->sum()),
            'totalmtAnuuelRevenuSalarial' => $this->money(0),
            'totalmtAbondement' => $this->money(0),
            'montantPermanent' => $this->money($staff->sum('paid')),
            'montantOccasionnel' => $this->money(0),
            'montantStagiaire' => $this->money($trainees->sum('paid')),
            'referenceDeclaration' => '',
        ]);

        $this->list('listPersonnelPermanent', 'PersonnelPermanent', $staff->map(fn (array $line) => [
            ...$this->identity($line, withPpr: true),
            'mtBrutTraitementSalaire' => $this->money($line['paid']),
            'periode' => $line['days'],
            'mtExonere' => $this->money($line['exempt']),
            'mtEcheances' => $this->money(0),
            'nbrReductions' => $line['dependents'],
            'mtIndemnite' => $this->money(0),
            'mtAvantages' => $this->money(0),
            'mtRevenuBrutImposable' => $this->money($line['gross']),
            'mtFraisProfess' => $this->money($line['professional_expenses']),
            'mtCotisationAssur' => $this->money($line['contributions']),
            'mtAutresRetenues' => $this->money(0),
            'mtRevenuNetImposable' => $this->money($line['taxable']),
            'mtTotalDeduction' => $this->money($line['deductions']),
            'irPreleve' => $this->money($line['ir']),
            'casSportif' => 'false',
            'numMatricule' => $line['matricule'],
            'datePermis' => '',
            'dateAutorisation' => '',
            'refSituationFamiliale' => ['code' => self::FAMILY_CODES[$line['marital_status'] ?? ''] ?? 'C'],
            'refTaux' => ['code' => $return->rate_codes[$line['expenses_rate']] ?? ''],
        ])->all());
        $this->list('listPersonnelOccasionnel', 'PersonnelOccasionnel', []);
        $this->list('listStagiaires', 'Stagiaire', $trainees->map(fn (array $line) => [
            ...$this->identity($line),
            'mtBrutTraitementSalaire' => $this->money($line['gross']),
            'mtBrutIndemnites' => $this->money($line['exempt']),
            'mtRetenues' => $this->money($line['deductions']),
            'mtRevenuNetImposable' => $this->money($line['taxable']),
            'periode' => $line['days'],
        ])->all());
        $this->list('listBeneficiaires', 'Beneficiaire', []);
        $this->list('listBeneficiairesPlanEpargne', 'BeneficiairePlanEpargne', []);
        $this->list('listVersements', 'VersementTraitementSalaire', $payments->map(function (float $ir, string $month) use ($return) {
            $payment = $return->payments[$month];

            return [
                'mois' => (int) $month,
                'totalVersement' => $this->money($ir),
                'dateDerniereVersment' => $payment['paid_on'], // spelled this way in the specification
                'listDetailPaiement' => ['DetailPaiementTraitementSalaire' => [
                    'reference' => $payment['reference'] ?? '',
                    'totalVerse' => $this->money($ir),
                    'principal' => $this->money($ir),
                    'penalite' => $this->money(0),
                    'majorations' => $this->money(0),
                    'dateVersement' => $payment['paid_on'],
                    'refMoyenPaiement' => ['code' => $return->payment_method],
                    'numQuittance' => $payment['receipt'] ?? '',
                ]],
            ];
        })->values()->all());

        $this->xml->endElement();
        $this->xml->endDocument();

        return $this->xml->outputMemory();
    }

    public static function fileName(int $year): string
    {
        return 'etat-9421_'.preg_replace('/\W/', '', (string) CompanySetting::current()->if_number)."_{$year}.xml";
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private function identity(array $line, bool $withPpr = false): array
    {
        return [
            'nom' => $line['last_name'],
            'prenom' => $line['first_name'],
            'adressePersonnelle' => $line['address'],
            'numCNI' => $line['cin'],
            'numCE' => '',
            ...($withPpr ? ['numPPR' => ''] : []),
            'numCNSS' => $line['cnss_number'],
            'ifu' => '',
        ];
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function list(string $name, string $row, array $rows): void
    {
        $this->xml->startElement($name);
        foreach ($rows as $fields) {
            $this->elements([$row => $fields]);
        }
        $this->xml->endElement();
    }

    /** @param  array<string, mixed>  $fields  Name => text, or nested elements. */
    private function elements(array $fields): void
    {
        foreach ($fields as $name => $value) {
            if (is_array($value)) {
                $this->xml->startElement($name);
                $this->elements($value);
                $this->xml->endElement();
            } else {
                $this->xml->writeElement($name, (string) $value);
            }
        }
    }

    private function money(float|int $amount): string
    {
        return number_format((float) $amount, 2, '.', '');
    }
}
