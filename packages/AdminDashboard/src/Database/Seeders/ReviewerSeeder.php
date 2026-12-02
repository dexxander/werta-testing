<?php

namespace AdminDashboard\Database\Seeders;

use AdminDashboard\Models\Reviewer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * DEMO ONLY: fictional professional reviewers. Safe to re-run (matches on email).
 * php artisan db:seed --class="AdminDashboard\Database\Seeders\ReviewerSeeder"
 */
class ReviewerSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['Dr. Aisyah Rahman', 'Clinical Psychologist', 'mental-health', 'Klang Valley Psychology Centre', 'PhD Clinical Psychology', 'MPS-CP-1187', 'aisyah.rahman@example.com', 'approved', true,
                'Works with adolescents on anxiety and mood. Reviews papers on mental health and wellbeing.'],
            ['Prof. Lim Wei Jie', 'Professor of Education', 'education', 'Northern Institute of Education', 'PhD Education', null, 'lim.weijie@example.com', 'approved', true,
                'Researches classroom practice and study skills. Reviews papers on education and careers.'],
            ['Dr. Kavitha Nair', 'Developmental Paediatrician', 'science', 'Seri Damai Child Health Clinic', 'MBBS, MRCPCH', 'MMC-58213', 'kavitha.nair@example.com', 'approved', true,
                'Specialises in child development and sleep. Reviews papers on health science and parenting.'],
            ['Tan Mei Ling', 'School Psychologist', 'social', 'Harmony Secondary School Network', 'MSc Educational Psychology', null, 'tan.meiling@example.com', 'approved', false,
                'Supports students with peer and family difficulties. Prefers to review anonymously.'],
            ['Nur Iman Zulkifli', 'Senior Counsellor', 'mental-health', 'Werta Counselling Services', 'M.Couns, Registered Counsellor', 'LKM-PA-03318', 'nur.iman@example.com', 'approved', false,
                'Leads the Werta counselling team. Reviews papers on wellbeing and help-seeking.'],
            ['Daniel Wong', 'Education Officer', 'education', 'Werta Learning Support', 'MEd Curriculum Studies', null, 'daniel.wong@example.com', 'approved', false,
                'Former secondary teacher. Reviews papers on study skills and school life.'],
            ['Dr. Priya Menon', 'Public Health Specialist', 'science', 'Werta Health Advisory Panel', 'MBBS, MPH', 'MMC-61027', 'priya.menon@example.com', 'approved', false,
                'Works on adolescent health programmes. Reviews science and health papers.'],
            ['Ahmad Syafiq', 'Career Counsellor', 'career', 'Werta Career Centre', 'BSc Psychology, Career Development Facilitator', null, 'ahmad.syafiq@example.com', 'approved', false,
                'Guides school leavers on further study and work. Reviews career papers.'],
        ];

        // Werta's internal panel. Reviewers are never named publicly.
        foreach ($rows as [$name, $title, $field, $inst, $qual, $reg, $email, $status, $public, $bio]) {
            Reviewer::updateOrCreate(['email' => $email], [
                'name' => $name, 'slug' => Str::slug($name), 'title' => $title, 'field' => $field,
                'institution' => $inst, 'qualifications' => $qual, 'registration_no' => $reg, 'bio' => $bio,
                'status' => $status, 'show_publicly' => false, 'origin' => 'internal',
                'approved_at' => $status === 'approved' ? now()->subMonths(3) : null,
            ]);
        }

        // An outside reviewer suggested by Counselor User, waiting for an admin to check the CV.
        $cv = 'reviewer-cvs/farid-hassan-cv.pdf';
        if (! Storage::disk('local')->exists($cv)) {
            Storage::disk('local')->put($cv, self::cvPdf([
                'Farid Hassan, M.Couns',
                'Registered Counsellor (LKM-PA-04512)',
                'Head of Guidance, Lembah Career Guidance Centre',
                '',
                'Experience',
                '2019 - now  Head of Guidance, Lembah Career Guidance Centre',
                '2014 - 2019 School Counsellor, SMK Taman Lembah',
                '',
                'Education',
                'Master of Counselling, 2014',
                '',
                'Contact: farid.hassan@example.com  |  +60 12-345 6789',
                '',
                'DEMO CV - fictional person',
            ]));
        }
        Reviewer::updateOrCreate(['email' => 'farid.hassan@example.com'], [
            'name' => 'Farid Hassan', 'slug' => 'farid-hassan', 'title' => 'Registered Counsellor', 'position' => 'Head of Guidance',
            'field' => 'career', 'institution' => 'Lembah Career Guidance Centre', 'qualifications' => 'M.Couns',
            'registration_no' => 'LKM-PA-04512', 'phone' => '+60 12-345 6789', 'cv_path' => $cv,
            'bio' => 'Career counsellor for school leavers.', 'origin' => 'external', 'status' => 'pending',
            'show_publicly' => false, 'suggested_by' => 'counselor:Counselor User', 'approved_at' => null,
        ]);
    }

    /** Minimal one-page PDF with plain text lines (demo CV). */
    private static function cvPdf(array $lines): string
    {
        $text = "BT /F1 12 Tf 72 760 Td 16 TL\n";
        foreach ($lines as $line) {
            $text .= '(' . str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line) . ") Tj T*\n";
        }
        $text .= 'ET';
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length ' . strlen($text) . " >>\nstream\n" . $text . "\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n" . $obj . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $o) {
            $pdf .= sprintf("%010d 00000 n \n", $o);
        }

        return $pdf . "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
    }
}
