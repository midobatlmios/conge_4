<?php

namespace App\Services\Analytics;

use App\Models\Candidate;
use Illuminate\Support\Carbon;

/**
 * The §10 sections of the year-end report as plain tables (roadmap 10.7),
 * read by both the Excel workbook (one sheet each) and the PDF (one section
 * each): the two files cannot disagree. Raw numbers; empty values are null.
 */
class YearEndTables
{
    private const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    /**
     * @param  array<string, mixed>  $extras  YearEndExtras::compute()
     * @return list<array{sheet: string, title: string, note: string, headings: list<string>, rows: list<list<mixed>>, total: bool}>
     */
    public function tables(array $extras): array
    {
        return array_values(array_filter([
            $extras['payroll'] ?? null ? $this->payroll($extras['payroll']) : null,
            ($extras['balance_forecast'] ?? null) !== null ? $this->balanceForecast($extras['balance_forecast']) : null,
            $extras['coverage'] ?? null ? $this->coverage($extras['coverage']) : null,
            $extras['absence_forecast'] ?? null ? $this->absenceForecast($extras['absence_forecast']) : null,
            $extras['funnel'] ?? null ? $this->funnel($extras['funnel']) : null,
            $extras['spread'] ?? null ? $this->spread($extras['spread']) : null,
        ]));
    }

    private function payroll(array $p): array
    {
        $rows = array_map(fn (array $row) => [$row['name'] ?? 'Sans département', $row['previous'], $row['current'], $row['change']], $p['departments']);
        $rows[] = ['Total', $p['total']['previous'], $p['total']['current'], $p['total']['change']];

        return [
            'sheet' => 'Masse salariale N-1',
            'title' => "Masse salariale par département — {$p['year']} et ".($p['year'] - 1),
            'note' => 'Salaires bruts mensuels de janvier à '.self::MONTHS[$p['months'] - 1].' des deux années ; chacun compté dans son département actuel.',
            'headings' => ['Département', 'Masse '.($p['year'] - 1).' (DH)', "Masse {$p['year']} (DH)", 'Évolution (%)'],
            'rows' => $rows,
            'total' => true,
        ];
    }

    private function balanceForecast(array $rows): array
    {
        return [
            'sheet' => 'Prévision des soldes',
            'title' => 'Prévision des soldes au 31 décembre',
            'note' => 'Au rythme de congés pris depuis le début de l’année (ou les congés déjà acceptés, s’ils sont plus nombreux). Employés avec au moins '.BalanceForecast::CONCERNED_DAYS.' jours restants ou des jours reportés perdus.',
            'headings' => ['Employé', 'Département', 'Acquis (j)', 'Reportés (j)', 'Pris (j)', 'Prévus (j)', 'Rythme (j/mois)', 'Restants prévus (j)', 'Échéance', 'Perdus (j)'],
            'rows' => array_map(fn (array $row) => [
                $row['name'], $row['department'], $row['earned'], $row['carried'], $row['taken'], $row['planned'], $row['pace'], $row['left'],
                Carbon::parse($row['horizon'])->format('d/m/Y').($row['contract_ends'] ? ' (fin de contrat)' : ''), $row['lost'],
            ], $rows),
            'total' => false,
        ];
    }

    private function coverage(array $c): array
    {
        return [
            'sheet' => 'Couverture',
            'title' => 'Couverture des équipes du '.Carbon::parse($c['from'])->format('d/m/Y').' au '.Carbon::parse($c['to'])->format('d/m/Y'),
            'note' => "Part de chaque département absente par jour ouvré, congés acceptés et demandes en attente compris. Seuil : {$c['threshold']} %.",
            'headings' => ['Département', 'Personnes', 'Pic d’absence (%)', 'Jour du pic', 'Jours au-dessus du seuil'],
            'rows' => array_map(function (array $group) use ($c) {
                $shares = array_map(fn (array $cell) => $cell['share'] ?? -1, $group['cells']);
                $peakDay = $group['peak'] === null ? null : $c['days'][array_search(max($shares), $shares, true)];

                return [$group['name'], $group['size'], $group['peak'], $peakDay ? Carbon::parse($peakDay)->format('d/m/Y') : null, $group['days_over']];
            }, $c['groups']),
            'total' => false,
        ];
    }

    private function absenceForecast(array $f): array
    {
        $rows = [];
        foreach ($f['groups'] as $group) {
            foreach (['sick' => 'Arrêts maladie', 'planned' => 'Congés planifiés'] as $kind => $label) {
                foreach ($group['months'] as $i => $cell) {
                    $value = $cell[$kind];
                    $rows[] = [
                        $group['name'], $label, Carbon::parse($f['months'][$i]['month'].'-01')->format('m/Y'), $value['years'],
                        $value['expected'], $value['low'], $value['high'], $value['actual'], $value['booked'],
                    ];
                }
            }
        }

        return [
            'sheet' => 'Prévision des absences',
            'title' => 'Prévision des absences par département',
            'note' => "Jours ouvrés attendus d’après les mêmes mois des années passées (jusqu’à 5 ans, au moins {$f['min_years']}), ramenés à l’effectif du mois. Mois terminés : prévision faite avec les années d’avant, et le réel.",
            'headings' => ['Département', 'Type', 'Mois', 'Années d’historique', 'Prévu (j)', 'Bas (j)', 'Haut (j)', 'Réel (j)', 'Déjà accepté (j)'],
            'rows' => $rows,
            'total' => false,
        ];
    }

    private function funnel(array $f): array
    {
        $rows = [];
        $offers = [...array_map(fn (array $offer) => [$offer['title'], $offer], $f['offers']), ['Toutes les offres', $f['total']]];
        foreach ($offers as [$title, $funnel]) {
            foreach ($f['stages'] as $stage) {
                $index = array_search($stage, $f['path'], true);
                $step = $index > 0 ? $funnel['steps'][$index - 1] : null;
                $rows[] = [$title, Candidate::STAGES[$stage], $funnel['reached'][$stage] ?? null, $funnel['current'][$stage], $step['conversion'] ?? null, $step['median_days'] ?? null];
            }
        }

        return [
            'sheet' => 'Recrutement',
            'title' => 'Entonnoir de recrutement par offre',
            'note' => 'Atteint : candidats arrivés au moins jusqu’à l’étape. Actuellement : les colonnes du tableau de recrutement. Conversion et médiane : depuis l’étape précédente.',
            'headings' => ['Offre', 'Étape', 'Atteint', 'Actuellement', 'Conversion (%)', 'Médiane (j)'],
            'rows' => $rows,
            'total' => false,
        ];
    }

    private function spread(array $s): array
    {
        $rows = [
            ...array_map(fn (array $row) => [$row['title'], 'Poste', $row['people'], $row['q1'], $row['median'], $row['q3']], $s['titles']),
            ...array_map(fn (array $row) => [$row['category'], 'Catégorie (autres postes)', $row['people'], $row['q1'], $row['median'], $row['q3']], $s['categories']),
        ];

        return [
            'sheet' => 'Écart des salaires',
            'title' => 'Écart des salaires par poste',
            'note' => "Salaire brut mensuel actuel des employés actifs. Groupes de moins de {$s['min_group']} personnes non affichés ({$s['hidden_people']} personnes) ; les petits postes sont regroupés par catégorie.",
            'headings' => ['Groupe', 'Type', 'Personnes', '1er quartile (DH)', 'Médiane (DH)', '3e quartile (DH)'],
            'rows' => $rows,
            'total' => false,
        ];
    }
}
