<?php

use App\Http\Controllers\SecureFileController;
use App\Livewire\AboutDeveloper;
use App\Livewire\ActivityIndex;
use App\Livewire\AidCampaignIndex;
use App\Livewire\AssistanceIndex;
use App\Livewire\Auth\Login;
use App\Livewire\ContactIndex;
use App\Livewire\DashboardComponent;
use App\Livewire\GuidelineIndex;
use App\Livewire\MedicalIndex;
use App\Livewire\MembershipIndex;
use App\Livewire\OfficialMailIndex;
use App\Livewire\PatientForm;
use App\Livewire\PatientIndex;
use App\Livewire\PatientShow;
use App\Livewire\PrintSettings;
use App\Livewire\ReportIndex;
use App\Livewire\UserIndex;
use App\Livewire\UserProfile;
use App\Models\AssistanceCampaign;
use App\Models\OfficialMail;
use App\Models\Patient;
use App\Services\AidDistributionService;
use App\Services\Word\AidCampaignWordReport;
use App\Services\Word\AidNonRecipientsWordReport;
use App\Services\Word\OfficialMailWordReport;
use App\Services\Word\PatientSummaryWordReport;
use App\Services\Word\SupportLetterWordReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware('guest')->group(function () {
    Route::match(['get', 'post'], '/login', Login::class)->name('login');
});

Route::post('/logout', function () {
    Auth::logout();
    session()->invalidate();
    session()->regenerateToken();
    return redirect()->route('login');
})->name('logout')->middleware('auth');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardComponent::class)->name('dashboard');
    Route::get('/patients', PatientIndex::class)->name('patients.index');
    Route::get('/patients/create', PatientForm::class)->name('patients.create')->middleware('can:edit-records');
    Route::get('/patients/{patient}', PatientShow::class)->name('patients.show');
    Route::get('/patients/{patient}/edit', PatientForm::class)->name('patients.edit')->middleware('can:edit-records');
    Route::get('/activities', ActivityIndex::class)->name('activities.index');
    Route::get('/assistances', AssistanceIndex::class)->name('assistances.index');
    Route::get('/aid-campaigns', AidCampaignIndex::class)->name('aid-campaigns.index');
    Route::get('/memberships', MembershipIndex::class)->name('memberships.index');
    Route::get('/contacts', ContactIndex::class)->name('contacts.index');
    Route::get('/medical', MedicalIndex::class)->name('medical.index');
    Route::get('/guidelines', GuidelineIndex::class)->name('guidelines.index');
    Route::get('/mails', OfficialMailIndex::class)->name('mails.index');
    Route::get('/reports', ReportIndex::class)->name('reports.index');
    Route::get('/about-dev', AboutDeveloper::class)->name('about.developer');
    Route::get('/profile', UserProfile::class)->name('profile');

    // Secure file endpoints (files live on the private disk)
    Route::controller(SecureFileController::class)->group(function () {
        Route::get('/patient-documents/{document}/view', 'viewDocument')->name('patient-documents.view');
        Route::get('/patient-documents/{document}/download', 'downloadDocument')->name('patient-documents.download');
        Route::get('/patient-documents/{document}/print', 'printDocument')->name('patient-documents.print');
        Route::get('/mails/{mail}/file', 'viewMail')->name('mails.file');
        Route::get('/guidelines/{guideline}/file', 'viewGuideline')->name('guidelines.file');
    });

    // Printable Views
    Route::get('/patients/{patient}/id-card', function (Patient $patient) {
        return view('print.id-card', compact('patient'));
    })->name('patients.id-card');

    Route::get('/patients/{patient}/support-letter', function (Patient $patient, Request $request) {
        return view('print.support-letter', ['patient' => $patient] + SupportLetterWordReport::fields($patient, $request));
    })->name('patients.support-letter');

    Route::get('/patients/{patient}/support-letter/word', function (Patient $patient, Request $request) {
        $fields = SupportLetterWordReport::fields($patient, $request);
        return SupportLetterWordReport::download($patient, $fields['recipient'], $fields['subject'], $fields['ref_no']);
    })->name('patients.support-letter.word');

    Route::get('/patients/{patient}/summary-report', function (Patient $patient) {
        $patient->load(['assistances', 'medicalLogs', 'documents', 'contacts', 'membershipPayments']);
        return view('print.summary-report', compact('patient'));
    })->name('patients.summary-report');

    Route::get('/patients/{patient}/summary-report/word', function (Patient $patient) {
        $patient->load(['assistances', 'medicalLogs']);
        return PatientSummaryWordReport::download($patient);
    })->name('patients.summary-report.word');

    Route::get('/aid-campaigns/{campaign}/print', function (AssistanceCampaign $campaign) {
        $campaign->load(['patients' => fn ($q) => $q->orderBy('assistance_campaign_patients.received_at')->orderBy('patients.id')]);
        return view('print.aid-campaign-report', compact('campaign'));
    })->name('aid-campaigns.print');

    Route::get('/aid-campaigns/{campaign}/word', function (AssistanceCampaign $campaign) {
        $campaign->load(['patients' => fn ($q) => $q->orderBy('assistance_campaign_patients.received_at')->orderBy('patients.id')]);
        return AidCampaignWordReport::download($campaign);
    })->name('aid-campaigns.word');

    Route::get('/aid-campaigns/{campaign}/non-recipients/print', function (AssistanceCampaign $campaign) {
        $patients = AidDistributionService::nonRecipientsQuery($campaign)->get();
        $distributed = $campaign->patients()->count();
        return view('print.aid-campaign-non-recipients', compact('campaign', 'patients', 'distributed'));
    })->name('aid-campaigns.non-recipients.print');

    Route::get('/aid-campaigns/{campaign}/non-recipients/word', function (AssistanceCampaign $campaign) {
        $patients = AidDistributionService::nonRecipientsQuery($campaign)->get();
        return AidNonRecipientsWordReport::download($campaign, $patients, $campaign->patients()->count());
    })->name('aid-campaigns.non-recipients.word');

    Route::get('/mails/{mail}/print', function (OfficialMail $mail) {
        return view('print.official-mail-print', compact('mail'));
    })->name('mails.print');

    Route::get('/mails/{mail}/word', function (OfficialMail $mail) {
        return OfficialMailWordReport::download($mail);
    })->name('mails.word');

    // Admin Only
    Route::get('/users', UserIndex::class)->name('users.index')->middleware('can:manage-users');
    Route::get('/print-settings', PrintSettings::class)->name('print-settings')->middleware('can:manage-users');
});
