<?php

namespace App\Services;

/**
 * Round 63: the single source for offer-letter PDFs.
 *
 * Every copy of an offer letter PDF comes from here — the attachment on
 * the candidate's Offer of Employment email, the download on the private
 * offer page, the download in the candidate dashboard, and the employer's
 * own download — so all of them render the same letter from the same
 * view (employers/offer_pdf) through the same engine chain
 * (PdfService/Gotenberg, Dompdf fallback), exactly as the employer's
 * Round 37 download did.
 *
 * The letterhead carries the employer's logo from their Company Profile
 * (employers.logo, a path under FCPATH) embedded as a data URI, which
 * renders identically in Chromium and Dompdf without a remote fetch.
 * Employers with no logo (or a missing file) get the clean text
 * letterhead — no placeholder imagery.
 */
class OfferLetterPdfService
{
    /**
     * The download/attachment file name for an offer — the same name the
     * employer's Round 37 download has always used.
     */
    public static function fileName($offer): string
    {
        helper('url');
        $cleanName = url_title($offer->candidate_name ?: 'Candidate') ?: 'Candidate';
        return 'Offer-Letter-' . $cleanName . '.pdf';
    }

    /**
     * The employer's profile logo as a data URI, or null when the
     * employer has no usable logo file.
     */
    public static function logoDataUri($employer): ?string
    {
        $logo = $employer->logo ?? null;
        if (empty($logo) || !is_string($logo)) {
            return null;
        }

        $path = FCPATH . $logo;
        if (!is_file($path)) {
            return null;
        }

        $mime = [
            'png'  => 'image/png',
            'jpg'  => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'gif'  => 'image/gif',
            'webp' => 'image/webp',
        ][strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;
        if ($mime === null) {
            return null;
        }

        $bytes = @file_get_contents($path);
        if ($bytes === false || $bytes === '') {
            return null;
        }

        return 'data:' . $mime . ';base64,' . base64_encode($bytes);
    }

    /**
     * Render the letter HTML (shared employers/offer_pdf view).
     */
    public static function renderHtml($offer, $employer): string
    {
        return view('employers/offer_pdf', [
            'offer'       => $offer,
            'employer'    => $employer,
            'logoDataUri' => self::logoDataUri($employer),
        ]);
    }

    /**
     * Generate the PDF into writable/temp and return its path, or null
     * when every engine failed. Never throws: callers treat the PDF as
     * an enhancement (an email still sends without its attachment).
     */
    public static function generate($offer, $employer): ?string
    {
        try {
            $html = self::renderHtml($offer, $employer);

            $tempPath = WRITEPATH . 'temp/';
            if (!is_dir($tempPath)) {
                mkdir($tempPath, 0777, true);
            }
            $pdfPath = $tempPath . 'offer-' . $offer->id . '-' . time() . '.pdf';

            try {
                // Use Enterprise PDF generator (Gotenberg) via PdfService
                PdfService::generateFromHtml($html, $pdfPath, 'portrait');
                if (is_file($pdfPath) && filesize($pdfPath) > 0) {
                    return $pdfPath;
                }
            } catch (\Throwable $e) {
                log_message('error', 'Offer letter PDF generation failed: ' . $e->getMessage());
            }

            // Fall back to Dompdf when it is installed (same as resumes).
            if (class_exists(\Dompdf\Dompdf::class)) {
                try {
                    $dompdf = new \Dompdf\Dompdf();
                    $dompdf->loadHtml($html);
                    $dompdf->setPaper('A4', 'portrait');
                    $dompdf->render();
                    if (file_put_contents($pdfPath, $dompdf->output()) !== false) {
                        return $pdfPath;
                    }
                } catch (\Throwable $dompdfError) {
                    log_message('error', 'Dompdf fallback also failed for offer letter: ' . $dompdfError->getMessage());
                }
            }

            return null;
        } catch (\Throwable $e) {
            log_message('error', 'OfferLetterPdfService failed for offer ' . ($offer->id ?? '?') . ': ' . $e->getMessage());
            return null;
        }
    }
}
