<?php

namespace App\Services;

use App\DTOs\RevisionReportDTO;
use App\Models\BookCopy;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use TCPDF;

/**
 * Generise PDF zapisnik o reviziji po uzoru na legacy
 * `revision_report.html.twig`, bez HTML izlaza.
 */
class RevisionReportPdfService
{
    private const FONT = 'freeserif';

    private const SECTION_STYLE = '<style>
        h2.section-title { font-size: 16pt; font-weight: bold; color: #1f4e79; margin-bottom: 2px; }
        p.section-subtitle { font-size: 9pt; color: #475569; margin-top: 0; margin-bottom: 10px; }
    </style>';

    public function render(RevisionReportDTO $report, string $locale): string
    {
        // Prvi prolaz određuje na kojim stranama počinju sekcije, kako bi
        // kartice sa prvе strane mogle da vode direktno na odgovarajuću tabelu.
        $sectionPages = $this->measureSectionPages($report, $locale);

        $pdf = $this->newPdf($locale);

        $this->writeSummary($pdf, $report, $locale, $sectionPages);
        $this->writeSections($pdf, $report, $locale);

        return $pdf->Output('', 'S');
    }

    /**
     * @return array<string, int>
     */
    private function measureSectionPages(RevisionReportDTO $report, string $locale): array
    {
        $pdf = $this->newPdf($locale);
        $this->writeSummary($pdf, $report, $locale);

        $pages = [];
        $this->writeSections($pdf, $report, $locale, $pages);

        return $pages;
    }

    /**
     * @param  array<string, int>|null  $sectionPages
     */
    private function writeSections(
        TCPDF $pdf,
        RevisionReportDTO $report,
        string $locale,
        ?array &$sectionPages = null,
    ): void {
        $this->writeSection($pdf, $report->outOfPlaceCopies, __('revision.report.sections.not_found', [], $locale), $locale, false, false, 'not_found', $sectionPages);
        $this->writeSection($pdf, $report->unusableCopies, __('revision.report.sections.unusable', [], $locale), $locale, false, false, 'unusable', $sectionPages);
        $this->writeSection($pdf, $report->outOfDateCopies, __('revision.report.sections.out_of_date', [], $locale), $locale, false, false, 'out_of_date', $sectionPages);
        $this->writeSection($pdf, $report->notReturnedCopies, __('revision.report.sections.not_returned', [], $locale), $locale, false, false, 'not_returned', $sectionPages);
        $this->writeSection($pdf, $report->recErrorCopies, __('revision.report.sections.rec_error', [], $locale), $locale, true, false, 'rec_error', $sectionPages);
        $this->writeSection($pdf, $report->confirmedCopies, __('revision.report.sections.confirmed', [], $locale), $locale, false, true, 'confirmed', $sectionPages);
    }

    private function newPdf(string $locale): TCPDF
    {
        $pdf = new class('L', PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false) extends TCPDF
        {
            public function Header(): void
            {
                $this->SetY(5);
                $this->SetFont('freeserif', '', 8);
                $this->SetTextColor(100, 116, 139);
                $this->Cell(0, 0, 'ebiblioteka.rs', 0, 0, 'L', false, 'https://ebiblioteka.rs');
            }

            public function Footer(): void
            {
                $this->SetY(-9);
                $this->SetFont('freeserif', '', 8);
                $this->SetTextColor(100, 116, 139);
                $this->Cell(110, 0, 'ebiblioteka.rs', 0, 0, 'L', false, 'https://ebiblioteka.rs');
                $this->Cell(
                    0,
                    0,
                    $this->getAliasNumPage().'/'.$this->getAliasNbPages(),
                    0,
                    0,
                    'R',
                );
            }
        };

        $pdf->SetCreator('Ebiblioteka.rs');
        $pdf->SetAuthor('Ebiblioteka.rs');
        $pdf->SetTitle(__('revision.report.title', [], $locale));
        $pdf->setPrintHeader(true);
        $pdf->setPrintFooter(true);
        $pdf->SetHeaderMargin(4);
        $pdf->setFooterMargin(8);
        $pdf->SetMargins(12, 16, 12);
        $pdf->SetAutoPageBreak(true, 16);
        $pdf->SetFont(self::FONT, '', 9);

        return $pdf;
    }

    /**
     * @param  array<string, int>  $sectionPages
     */
    private function writeSummary(
        TCPDF $pdf,
        RevisionReportDTO $report,
        string $locale,
        array $sectionPages = [],
    ): void {
        $rows = [
            ['label' => __('revision.report.inventory', [], $locale), 'value' => $report->countCopiesInventar, 'section' => null],
            ['label' => __('revision.report.deleted_before', [], $locale), 'value' => $report->countDeletedCopiesBeforeFrom, 'section' => null],
            ['label' => __('revision.report.not_found', [], $locale), 'value' => $report->countOutOfPlaceCopies, 'section' => 'not_found'],
            ['label' => __('revision.report.not_returned', [], $locale), 'value' => $report->countNotReturnedCopies, 'section' => 'not_returned'],
            ['label' => __('revision.report.fund_now', [], $locale), 'value' => $report->countFondNow, 'section' => 'confirmed'],
            ['label' => __('revision.report.unusable', [], $locale), 'value' => $report->countUnusableCopies, 'section' => 'unusable'],
            ['label' => __('revision.report.out_of_date', [], $locale), 'value' => $report->countOutOfDateCopies, 'section' => 'out_of_date'],
            ['label' => __('revision.report.rec_error', [], $locale), 'value' => $report->countRecErrorCopies, 'section' => 'rec_error'],
        ];

        $summaryRows = array_chunk($rows, 2);

        $html = '<style>
            h1.title { font-size: 24pt; font-weight: bold; color: #111827; text-align: center; margin-top: 10px; margin-bottom: 4px; }
            .accent { border-top: 3px solid #1f4e79; margin: 8px 0 18px 0; }
            table.meta { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
            table.meta td { padding: 4px 0; vertical-align: top; }
            table.meta td.label { width: 24%; font-size: 9pt; color: #64748b; }
            table.meta td.value { font-size: 12pt; font-weight: bold; color: #111827; }
            h2.summary-title { font-size: 14pt; font-weight: bold; color: #1f4e79; margin-bottom: 8px; }
            table.summary-grid { width: 100%; border-collapse: separate; border-spacing: 5px; }
            td.summary-card { background-color: #eff6ff; border: 1px solid #bfdbfe; padding: 8px 10px; vertical-align: top; }
            .summary-label { font-size: 10.5pt; line-height: 1.3; color: #334155; }
            .summary-link { color: #1f4e79; text-decoration: underline; }
            .summary-value { font-size: 18pt; font-weight: bold; color: #1f4e79; }
            p.note { font-size: 8.5pt; color: #64748b; margin-top: 14px; }
        </style>';

        $html .= '<h1 class="title">'.$this->e(__('revision.report.title', [], $locale)).'</h1>';
        $html .= '<div class="accent"></div>';
        $html .= '<table class="meta">';
        $html .= '<tr><td class="label">'.$this->e(__('revision.report.library', [], $locale)).'</td><td class="value">'.$this->e($report->library->name).'</td></tr>';
        $html .= '<tr><td class="label">'.$this->e(__('revision.report.period_label', [], $locale)).'</td><td class="value">'
            .$this->e($this->date($report->from)).' – '.$this->e($this->date($report->to)).'</td></tr>';
        $html .= '<tr><td class="label">'.$this->e(__('revision.report.generated_at', [], $locale)).'</td><td class="value">'
            .$this->e(now()->format('d.m.Y H:i')).'</td></tr>';
        $html .= '</table>';
        $html .= '<h2 class="summary-title">'.$this->e(__('revision.report.summary', [], $locale)).'</h2>';
        $html .= '<table class="summary-grid">';

        foreach ($summaryRows as $pair) {
            $html .= '<tr>';

            foreach ($pair as $item) {
                $label = $this->e($item['label']);

                if ($item['section'] !== null && isset($sectionPages[$item['section']])) {
                    $label = '<a href="#'.$sectionPages[$item['section']].',0" class="summary-link">'.$label.'</a>';
                }

                $html .= '<td class="summary-card" width="50%"><span class="summary-label">'.$label.'</span><br>'
                    .'<span class="summary-value">'.$item['value'].'</span></td>';
            }

            if (count($pair) === 1) {
                $html .= '<td width="50%"></td>';
            }

            $html .= '</tr>';
        }

        $html .= '</table>';
        $html .= '<p class="note">'.$this->e(__('revision.report.note', [], $locale)).'</p>';

        $pdf->AddPage();
        $pdf->writeHTML($html, true, false, true, false, '');
    }

    /**
     * @param  Collection<int, BookCopy>  $copies
     */
    private function writeSection(
        TCPDF $pdf,
        Collection $copies,
        string $title,
        string $locale,
        bool $includeRecErrorNotice = false,
        bool $includeConfirmations = false,
        ?string $pageKey = null,
        ?array &$sectionPages = null,
    ): void {
        if ($copies->isEmpty()) {
            return;
        }

        $pdf->AddPage();

        if ($pageKey !== null && $sectionPages !== null) {
            $sectionPages[$pageKey] = $pdf->getPage();
        }

        $pdf->writeHTML(
            self::SECTION_STYLE
            .'<h2 class="section-title">'.$this->e($title).'</h2>'
            .'<p class="section-subtitle">'.$this->e(__('revision.report.section_count', ['count' => count($copies)], $locale)).'</p>',
            true,
            false,
            true,
            false,
            '',
        );

        $columns = $this->columns($locale, $includeRecErrorNotice, $includeConfirmations);
        $widths = $this->widthsInMillimeters($pdf, $this->columnWidths($includeRecErrorNotice, $includeConfirmations));
        $this->writeTableHeader($pdf, $columns, $widths);
        $this->writeTableRows($pdf, $copies, $columns, $widths, $includeRecErrorNotice, $includeConfirmations);
    }

    /**
     * @param  array<int, int>  $percentages
     * @return array<int, float>
     */
    private function widthsInMillimeters(TCPDF $pdf, array $percentages): array
    {
        $available = $pdf->getPageWidth() - 24;

        return array_map(fn (int $percent): float => $available * $percent / 100, $percentages);
    }

    /**
     * @return array<int, string>
     */
    private function columns(string $locale, bool $includeRecErrorNotice, bool $includeConfirmations): array
    {
        $columns = [
            __('revision.report.columns.barcode', [], $locale),
            __('revision.report.columns.order_number', [], $locale),
            __('revision.report.columns.title', [], $locale),
            __('revision.report.columns.authors', [], $locale),
            __('revision.report.columns.publisher', [], $locale),
            __('revision.report.columns.year', [], $locale),
            __('revision.report.columns.place', [], $locale),
            __('revision.report.columns.price', [], $locale),
            __('revision.report.columns.notice', [], $locale),
        ];

        if ($includeRecErrorNotice) {
            $columns[] = __('revision.report.columns.rec_error_notice', [], $locale);
        }

        if ($includeConfirmations) {
            $columns[] = __('revision.report.columns.confirmation_dates', [], $locale);
        }

        return $columns;
    }

    /**
     * @return array<int, int>
     */
    private function columnWidths(bool $includeRecErrorNotice, bool $includeConfirmations): array
    {
        if ($includeConfirmations) {
            return [6, 7, 19, 14, 11, 5, 7, 5, 8, 18];
        }

        if ($includeRecErrorNotice) {
            return [7, 8, 20, 14, 11, 5, 7, 5, 9, 14];
        }

        return [8, 9, 22, 16, 13, 6, 8, 6, 12];
    }

    /**
     * @return array<int, string|null>
     */
    private function rowValues(BookCopy $copy, bool $includeRecErrorNotice, bool $includeConfirmations): array
    {
        $values = [
            $copy->barcode,
            $copy->order_number,
            $copy->book?->name,
            $copy->book?->authors->map(fn ($author): string => $author->displayName())->join('; '),
            $copy->publisher,
            $copy->publish_year,
            $copy->publish_place,
            $copy->price,
            $copy->notice,
        ];

        if ($includeRecErrorNotice) {
            $values[] = $copy->rec_error_notice;
        }

        if ($includeConfirmations) {
            $values[] = $copy->confirmations
                ->map(fn ($confirmation): string => $this->date($confirmation->confirmed_on?->toDateString()))
                ->join(', ');
        }

        return $values;
    }

    /**
     * @param  array<int, string>  $columns
     * @param  array<int, float>  $widths
     */
    private function writeTableHeader(TCPDF $pdf, array $columns, array $widths): void
    {
        $pdf->SetFont(self::FONT, 'B', 9);
        $pdf->SetTextColor(17, 24, 39);
        $pdf->SetDrawColor(148, 163, 184);
        $pdf->SetFillColor(219, 234, 254);

        $height = 10.0;

        foreach ($columns as $index => $label) {
            $height = max($height, $pdf->getStringHeight($widths[$index], $label) + 3);
        }

        foreach ($columns as $index => $label) {
            $pdf->MultiCell(
                $widths[$index],
                $height,
                $label,
                1,
                'L',
                true,
                0,
                '',
                '',
                true,
                0,
                false,
                true,
                $height,
                'M',
            );
        }

        $pdf->Ln($height);
    }

    /**
     * @param  Collection<int, BookCopy>  $copies
     * @param  array<int, string>  $columns
     * @param  array<int, float>  $widths
     */
    private function writeTableRows(
        TCPDF $pdf,
        Collection $copies,
        array $columns,
        array $widths,
        bool $includeRecErrorNotice,
        bool $includeConfirmations,
    ): void {
        $alignments = $this->alignments($includeRecErrorNotice, $includeConfirmations);
        $rowIndex = 0;

        $pdf->SetFont(self::FONT, '', 10);
        $pdf->SetTextColor(17, 24, 39);
        $pdf->SetDrawColor(148, 163, 184);

        foreach ($copies as $copy) {
            $values = $this->rowValues($copy, $includeRecErrorNotice, $includeConfirmations);
            $height = $this->rowHeight($pdf, $values, $widths);

            if ($pdf->getY() + $height > $pdf->getPageHeight() - 16) {
                $pdf->AddPage();
                $this->writeTableHeader($pdf, $columns, $widths);
                $pdf->SetFont(self::FONT, '', 10);
                $pdf->SetTextColor(17, 24, 39);
                $pdf->SetDrawColor(148, 163, 184);
            }

            $pdf->SetFillColor($rowIndex % 2 === 0 ? 255 : 248, $rowIndex % 2 === 0 ? 255 : 250, $rowIndex % 2 === 0 ? 255 : 252);

            foreach ($values as $index => $value) {
                $pdf->MultiCell(
                    $widths[$index],
                    $height,
                    (string) ($value ?? ''),
                    1,
                    $alignments[$index],
                    true,
                    0,
                    '',
                    '',
                    true,
                    0,
                    false,
                    true,
                    $height,
                    'T',
                );
            }

            $pdf->Ln($height);
            $rowIndex++;
        }
    }

    /**
     * @param  array<int, string|null>  $values
     * @param  array<int, float>  $widths
     */
    private function rowHeight(TCPDF $pdf, array $values, array $widths): float
    {
        $height = 8.0;

        foreach ($values as $index => $value) {
            $height = max($height, $pdf->getStringHeight($widths[$index], (string) ($value ?? '')) + 3);
        }

        return $height;
    }

    /**
     * @return array<int, string>
     */
    private function alignments(bool $includeRecErrorNotice, bool $includeConfirmations): array
    {
        $alignments = ['C', 'C', 'L', 'L', 'L', 'C', 'L', 'R', 'L'];

        if ($includeRecErrorNotice) {
            $alignments[] = 'L';
        }

        if ($includeConfirmations) {
            $alignments[] = 'L';
        }

        return $alignments;
    }

    private function date(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return Carbon::parse($value)->format('d.m.Y');
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
