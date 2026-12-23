<?php

namespace Tests\Feature;

use App\Enums\FundingSource;
use App\Enums\Gender;
use App\Enums\UserRole;
use App\Livewire\ReportIndex;
use App\Models\Assistance;
use App\Models\AssistanceCampaign;
use App\Models\MedicalLog;
use App\Models\OfficialMail;
use App\Models\Patient;
use App\Models\User;
use App\Services\AidDistributionService;
use App\Services\CodeGenerator;
use DOMDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class WordReportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::create([
            'name' => 'Staff',
            'username' => 'word_staff',
            'email' => 'word_staff@test.com',
            'password' => 'password',
            'role' => UserRole::Staff,
            'is_active' => true,
        ]));
    }

    private function makePatient(array $attributes = []): Patient
    {
        return Patient::create(array_merge([
            'patient_code' => CodeGenerator::next(Patient::class, 'patient_code', 'PAT'),
            'first_name' => 'Aram',
            'father_name' => 'Kawa',
            'grandfather_name' => 'Ali',
            'full_name' => 'Aram Kawa Ali',
            'gender' => Gender::Male,
            'phone' => '07701234567',
        ], $attributes))->fresh();
    }

    private function makeCampaign(): AssistanceCampaign
    {
        return AssistanceCampaign::create([
            'title' => 'Oil & Rice',
            'category' => 'food',
            'source_funder' => 'Qaiwan',
            'amount_per_patient' => 0,
            'max_recipients' => 5,
            'campaign_date' => '2026-08-20',
            'distribution_date' => '2026-08-22',
            'status' => 'active',
        ]);
    }

    /**
     * Opens the downloaded .docx and returns its text, checking it is a file Word can open
     * and that it carries no signature or stamp image (only the logo).
     */
    private function wordText(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'docx');
        file_put_contents($path, $content);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true, 'the download must be a .docx (zip) file');
        $xml = $zip->getFromName('word/document.xml');
        $media = array_filter(
            array_map(fn ($i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1)),
            fn ($name) => str_starts_with($name, 'word/media/'),
        );
        $zip->close();
        unlink($path);

        $document = new DOMDocument;
        $this->assertTrue($document->loadXML($xml), 'document.xml must be valid XML even with "&" in the data');
        $this->assertCount(1, $media, 'only the logo: no signature or stamp in a file anyone can edit');

        return $document->textContent;
    }

    private function downloaded(TestResponse $response, string $filename): string
    {
        $response->assertOk()->assertDownload($filename);

        return $this->wordText(file_get_contents($response->baseResponse->getFile()->getPathname()));
    }

    public function test_non_recipients_list_downloads_as_word(): void
    {
        $campaign = $this->makeCampaign();
        $given = $this->makePatient(['full_name' => 'Given One']);
        $this->makePatient(['full_name' => 'Missed & One', 'district' => 'Dukan', 'neighborhood' => 'Nawroz', 'membership_number' => 'M-77']);
        AidDistributionService::distribute($campaign, $given, '2026-08-22');

        $text = $this->downloaded(
            $this->get(route('aid-campaigns.non-recipients.word', $campaign)),
            "aid-non-recipients-{$campaign->report_number}.docx",
        );

        foreach (['Oil & Rice', 'Missed & One', 'Dukan', 'Nawroz', 'M-77', 'هەرگیز وەرینەگرتووە'] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
        $this->assertStringNotContainsString('Given One', $text);
    }

    public function test_patient_summary_downloads_as_word(): void
    {
        $patient = $this->makePatient(['full_name' => 'Sara & Kawa', 'hiwa_code' => 'HW-123']);
        MedicalLog::create([
            'patient_id' => $patient->id, 'log_date' => '2026-05-03', 'log_type' => 'hospital_visit',
            'hospital_name' => 'Hiwa Hospital', 'factor_name_dose' => 'Factor VIII 1000IU',
        ]);
        Assistance::create([
            'assistance_number' => 'AID-W-1', 'patient_id' => $patient->id, 'assistance_date' => '2026-06-01',
            'category' => 'financial', 'amount' => 250000, 'funding_source' => FundingSource::MembershipIncome,
        ]);

        $text = $this->downloaded(
            $this->get(route('patients.summary-report.word', $patient)),
            "patient-summary-{$patient->patient_code}.docx",
        );

        foreach (['Sara & Kawa', 'HW-123', $patient->patient_code, 'Hiwa Hospital', 'Factor VIII 1000IU', '2026-05-03', 'AID-W-1', '250,000'] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
    }

    public function test_support_letter_downloads_as_word_with_the_typed_fields(): void
    {
        $patient = $this->makePatient(['medical_notes' => 'Needs factor weekly', 'voting_card_number' => 'VOTE-555']);

        $text = $this->downloaded(
            $this->get(route('patients.support-letter.word', [$patient, 'recipient' => 'Sulaimani Directorate', 'subject' => 'Treatment support', 'ref_no' => '351'])),
            "support-letter-{$patient->patient_code}.docx",
        );

        foreach (['Sulaimani Directorate', 'Treatment support', '351', 'Needs factor weekly', 'نەخۆشی خوێنبەربوونی بۆماوەیی هەیە', 'بۆ بەڕێز :', 'بابەت :'] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
        $this->assertStringNotContainsString('VOTE-555', $text);
    }

    public function test_support_letter_word_uses_the_same_defaults_as_the_printed_letter(): void
    {
        $patient = $this->makePatient();
        $reference = 'SUP-'.date('Y').'-'.str_pad($patient->id, 4, '0', STR_PAD_LEFT);

        $this->get(route('patients.support-letter', $patient))->assertOk()->assertSee($reference);

        $text = $this->downloaded($this->get(route('patients.support-letter.word', $patient)), "support-letter-{$patient->patient_code}.docx");
        $this->assertStringContainsString($reference, $text);
        $this->assertStringContainsString('لایەنی پەیوەندیدار', $text);
    }

    public function test_official_mail_downloads_as_word(): void
    {
        $mail = OfficialMail::create([
            'mail_number' => '2026/045',
            'direction' => 'outgoing',
            'stamp_type' => 'online',
            'mail_date' => '2026-09-14',
            'sender_recipient' => 'Health Directorate',
            'reason_subject' => 'Factor & supplies',
            'letter_body' => "First line of the letter\nSecond line",
        ]);

        $text = $this->downloaded($this->get(route('mails.word', $mail)), 'official-mail-2026-045.docx');

        foreach (['2026/045', '2026-09-14', 'Health Directorate', 'Factor & supplies', 'First line of the letter', 'Second line'] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
    }

    public function test_official_mail_without_a_body_gets_the_default_text_in_print_and_word(): void
    {
        $mail = OfficialMail::create([
            'mail_number' => 'OUT-1', 'direction' => 'outgoing', 'mail_date' => '2026-09-14',
            'sender_recipient' => 'Health Directorate', 'reason_subject' => 'Request',
        ]);

        $this->get(route('mails.print', $mail))->assertOk()->assertSee('داواکارین لە بەڕێزتان هاوکاری');
        $this->assertStringContainsString('داواکارین لە بەڕێزتان هاوکاری', $this->downloaded($this->get(route('mails.word', $mail)), 'official-mail-OUT-1.docx'));
    }

    public function test_reports_page_exports_the_selected_columns_to_word(): void
    {
        $this->makePatient(['full_name' => 'Listed & Patient', 'national_id' => 'NID-42', 'phone' => '07709998877']);

        $component = Livewire::test(ReportIndex::class)
            ->call('toggleColumn', 'phone')
            ->call('exportWord')
            ->assertFileDownloaded('patient-report-'.now()->format('Y-m-d').'.docx');

        $text = $this->wordText(base64_decode($component->effects['download']['content']));
        foreach (['ڕاپۆرتی هەموو نەخۆشەکان', 'Listed & Patient', 'NID-42', 'کۆی گشتی: 1'] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
        $this->assertStringNotContainsString('07709998877', $text, 'a column switched off is left out, as in Excel');
    }

    public function test_reports_page_exports_the_assistance_report_to_word(): void
    {
        $patient = $this->makePatient(['full_name' => 'Helped Patient']);
        Assistance::create([
            'assistance_number' => 'AID-R-9', 'patient_id' => $patient->id, 'assistance_date' => '2026-06-01',
            'category' => 'financial', 'amount' => 100000, 'funding_source' => FundingSource::MembershipIncome,
        ]);

        $component = Livewire::test(ReportIndex::class)
            ->set('reportType', 'assistance_summary')
            ->call('exportWord')
            ->assertFileDownloaded('assistance-report-'.now()->format('Y-m-d').'.docx');

        $text = $this->wordText(base64_decode($component->effects['download']['content']));
        foreach (['ڕاپۆرتی هاوکاری', 'AID-R-9', 'Helped Patient', '2026-06-01'] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
    }

    public function test_excel_export_is_unchanged_by_the_shared_export_data(): void
    {
        $this->makePatient(['full_name' => 'Excel Patient']);

        $component = Livewire::test(ReportIndex::class)->call('exportExcel')->assertFileDownloaded('patient_report_'.date('Y-m-d').'.xls');

        $this->assertStringContainsString('<td>Excel Patient</td>', base64_decode($component->effects['download']['content']));
    }

    public function test_word_downloads_need_login(): void
    {
        $patient = $this->makePatient();
        $mail = OfficialMail::create([
            'mail_number' => 'OUT-2', 'direction' => 'outgoing', 'mail_date' => '2026-09-14',
            'sender_recipient' => 'X', 'reason_subject' => 'Y',
        ]);
        $urls = [
            route('aid-campaigns.non-recipients.word', $this->makeCampaign()),
            route('patients.summary-report.word', $patient),
            route('patients.support-letter.word', $patient),
            route('mails.word', $mail),
        ];

        auth()->logout();

        foreach ($urls as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    public function test_word_buttons_appear_on_their_pages(): void
    {
        $patient = $this->makePatient();
        $mail = OfficialMail::create([
            'mail_number' => 'OUT-3', 'direction' => 'outgoing', 'mail_date' => '2026-09-14',
            'sender_recipient' => 'X', 'reason_subject' => 'Y',
        ]);
        $campaign = $this->makeCampaign();

        $this->get(route('patients.show', $patient))
            ->assertOk()
            ->assertSee(route('patients.summary-report.word', $patient))
            ->assertSee(route('patients.support-letter.word', $patient));
        $this->get(route('mails.index'))->assertOk()->assertSee(route('mails.word', $mail));
        $this->get(route('aid-campaigns.index'))->assertOk()->assertSee(route('aid-campaigns.non-recipients.word', $campaign));
        $this->get(route('reports.index'))->assertOk()->assertSee('exportWord');
    }
}
