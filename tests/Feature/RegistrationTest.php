<?php

namespace Tests\Feature;

use App\Mail\RegistrationSubmitted;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function payload(array $overrides = []): array
    {
        $data = require base_path('tests/Fixtures/registration.php');

        // As the browser sends it: formatted phone, booleans, honeypot.
        return array_merge($data, ['mobile' => '050-5773045', 'website' => ''], $overrides);
    }

    public function test_form_page_renders_without_recipient_emails(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('טופס רישום להנדסאים')
            ->assertSee('שכר הלימוד במלואו (שייקבע בנהלי מה"ט) + 200 ₪ דמי פתיחת תיק ורישום')
            ->assertDontSee('@example.org');
    }

    public function test_branch_link_locks_the_branch(): void
    {
        $this->get('/haifa')->assertOk()->assertSee('"lockedBranch":"haifa"', false);
        $this->get('/no-such-branch')->assertNotFound();
    }

    public function test_branches_and_majors_follow_the_college_list(): void
    {
        $branches = config('registration.branches');

        $this->assertSame(['haifa', 'petah-tikva', 'rishon', 'ashdod', 'jerusalem', 'eilat'], array_keys($branches));
        $this->assertCount(8, config('registration.majors'));
    }

    public function test_every_branch_has_its_own_link(): void
    {
        foreach (array_keys(config('registration.branches')) as $branch) {
            $this->get("/{$branch}")->assertOk()->assertSee('"lockedBranch":"'.$branch.'"', false);
        }
    }

    public function test_token_endpoint_returns_a_fresh_csrf_token(): void
    {
        $this->getJson('/token')->assertOk()->assertJsonStructure(['token']);
    }

    public function test_outside_production_the_email_is_redirected_to_the_test_recipient(): void
    {
        // Non-production is the default test environment (APP_ENV=testing);
        // the branch's real address must never see a non-production submission.
        $this->postJson('/register', $this->payload())
            ->assertOk()
            ->assertJson(['ok' => true, 'branch' => 'ירושלים']);

        Mail::assertSent(RegistrationSubmitted::class, function (RegistrationSubmitted $mail) {
            return $mail->hasTo(config('registration.test_recipient'))
                && ! $mail->hasTo('anatw@college.org.il')
                && $mail->hasSubject('[בדיקה] טופס רישום הנדסאים - ענת וולפמן - חשמל')
                && $mail->hasReplyTo('anat@example.com')
                && str_starts_with($mail->pdf, '%PDF')
                && $mail->data['mobile'] === '0505773045'
                && $mail->testMode === true;
        });
    }

    public function test_in_production_the_email_goes_to_the_branchs_real_addresses(): void
    {
        // Simulating 'production' here also lifts Laravel's own CSRF bypass
        // for the test environment, so the middleware is disabled explicitly.
        $this->withoutMiddleware(PreventRequestForgery::class);
        $this->app->detectEnvironment(fn () => 'production');

        $this->postJson('/register', $this->payload(['branch' => 'haifa', 'major' => 'מכונות']))->assertOk();

        Mail::assertSent(RegistrationSubmitted::class, function (RegistrationSubmitted $mail) {
            return $mail->hasTo('yuvalbe@college.org.il')
                && $mail->hasTo('maayanc2@college.org.il')
                && ! $mail->hasTo(config('registration.test_recipient'))
                && $mail->hasSubject('טופס רישום הנדסאים - ענת וולפמן - מכונות')
                && $mail->testMode === false;
        });
        Mail::assertSentCount(1);
    }

    public function test_a_branch_with_no_real_address_on_file_falls_back_to_the_college_info_address(): void
    {
        $this->withoutMiddleware(PreventRequestForgery::class);
        $this->app->detectEnvironment(fn () => 'production');

        $this->postJson('/register', $this->payload(['branch' => 'eilat', 'major' => 'אדריכלות ועיצוב פנים']))->assertOk();

        Mail::assertSent(RegistrationSubmitted::class, fn ($mail) => $mail->hasTo(config('registration.brand.email')));
    }

    public function test_rejects_id_with_wrong_check_digit(): void
    {
        $this->postJson('/register', $this->payload(['idNumber' => '011112222']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['idNumber' => 'ספרת ביקורת']);

        Mail::assertNothingSent();
    }

    public function test_every_branch_accepts_every_major(): void
    {
        // Mechanical engineering was once Haifa/Ashdod only; now any branch takes any major.
        $this->postJson('/register', $this->payload(['branch' => 'eilat', 'major' => 'מכונות']))->assertOk();
    }

    public function test_rejects_a_major_that_is_not_on_the_list(): void
    {
        $this->postJson('/register', $this->payload(['major' => 'רפואה']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('major');
    }

    public function test_rejects_an_underage_candidate(): void
    {
        $under18 = now()->subYears(17)->format('Y-m-d');

        $this->postJson('/register', $this->payload(['birthDate' => $under18]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('birthDate');
    }

    public function test_checks_date_consistency(): void
    {
        $this->postJson('/register', $this->payload(['aliyahDate' => '1991-09-01']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('aliyahDate');

        $this->postJson('/register', $this->payload(['releaseDate' => '2015-01-01']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('releaseDate');
    }

    public function test_requires_service_dates_unless_not_serving(): void
    {
        $this->postJson('/register', $this->payload(['enlistDate' => null, 'releaseDate' => null]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['enlistDate', 'releaseDate']);

        // "לא" drops the dates in prepareForValidation, so they're not required.
        $this->postJson('/register', $this->payload([
            'serviceType' => 'לא', 'personalNumber' => null, 'enlistDate' => null, 'releaseDate' => null,
        ]))->assertOk();
    }

    public function test_requires_commitment_and_signature(): void
    {
        $this->postJson('/register', $this->payload(['commitmentAccepted' => false, 'signature' => '']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['commitmentAccepted', 'signature']);
    }

    public function test_requires_privacy_policy_acceptance(): void
    {
        $this->postJson('/register', $this->payload(['privacyPolicyAccepted' => false]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('privacyPolicyAccepted');
    }

    public function test_requires_certificate_details_only_for_partial_bagrut(): void
    {
        $this->postJson('/register', $this->payload(['certificateType' => 'בגרות חלקית', 'certificateDetails' => null]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('certificateDetails');

        $this->postJson('/register', $this->payload([
            'certificateType' => 'בגרות חלקית', 'certificateDetails' => '4 יחידות שהושלמו באוניברסיטה הפתוחה',
        ]))->assertOk();

        Mail::assertSent(RegistrationSubmitted::class, fn ($mail) => $mail->data['certificateDetails'] === '4 יחידות שהושלמו באוניברסיטה הפתוחה');
    }

    public function test_certificate_details_is_dropped_unless_partial_bagrut(): void
    {
        $this->postJson('/register', $this->payload(['certificateDetails' => 'משהו שלא אמור להישמר']))->assertOk();

        Mail::assertSent(RegistrationSubmitted::class, fn ($mail) => $mail->data['certificateDetails'] === null);
    }

    public function test_rejects_a_city_or_street_with_latin_letters(): void
    {
        $this->postJson('/register', $this->payload(['city' => 'Jerusalem']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('city');
    }

    public function test_accepts_a_numbered_street_name(): void
    {
        // Some Israeli streets are named by number (e.g. in Eilat).
        $this->postJson('/register', $this->payload(['street' => 'רחוב 2']))->assertOk();
    }

    public function test_conditional_fields_are_dropped(): void
    {
        $this->postJson('/register', $this->payload([
            'birthCountry' => 'ישראל',
            'aliyahDate' => '1991-01-01',
            'serviceType' => 'לא',
            'enlistDate' => '2016-08-01',
        ]))->assertOk();

        Mail::assertSent(RegistrationSubmitted::class, fn ($mail) => $mail->data['aliyahDate'] === null
            && $mail->data['enlistDate'] === null
            && $mail->data['personalNumber'] === null);
    }

    public function test_honeypot_returns_success_without_sending(): void
    {
        $this->postJson('/register', $this->payload(['website' => 'http://spam.example']))
            ->assertOk()
            ->assertJsonMissingPath('pdf');

        Mail::assertNothingSent();
    }

    public function test_the_success_response_carries_the_candidates_own_pdf_copy(): void
    {
        $response = $this->postJson('/register', $this->payload())
            ->assertOk()
            ->assertJsonStructure(['pdf', 'pdfFilename']);

        $this->assertStringStartsWith('registration-123456782-', $response->json('pdfFilename'));
        $this->assertStringStartsWith('%PDF', base64_decode($response->json('pdf')));
    }

    public function test_blocks_resending_the_same_registration(): void
    {
        $this->postJson('/register', $this->payload())->assertOk();
        $this->postJson('/register', $this->payload())->assertStatus(409);

        Mail::assertSentCount(1);
    }

    public function test_rate_limits_by_ip(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/register', $this->payload(['idNumber' => '011112222']))->assertUnprocessable();
        }

        $this->postJson('/register', $this->payload())->assertStatus(429);
    }

    public function test_a_discharge_certificate_can_be_attached_for_tzahal_service(): void
    {
        $this->post('/register', $this->payload([
            'dischargeCertificate' => UploadedFile::fake()->create('discharge.pdf', 200, 'application/pdf'),
        ]), ['Accept' => 'application/json'])->assertOk();

        Mail::assertSent(RegistrationSubmitted::class, function (RegistrationSubmitted $mail) {
            return count($mail->extraAttachments) === 1
                && str_starts_with($mail->extraAttachments[0]['name'], 'discharge-certificate-123456782')
                && $mail->data['dischargeCertificateAttached'] === true
                && ! array_key_exists('dischargeCertificate', $mail->data);
        });
    }

    public function test_a_discharge_certificate_is_rejected_unless_service_type_is_tzahal(): void
    {
        $this->post('/register', $this->payload([
            'serviceType' => 'שירות לאומי',
            'dischargeCertificate' => UploadedFile::fake()->create('discharge.pdf', 200, 'application/pdf'),
        ]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('dischargeCertificate');

        Mail::assertNothingSent();
    }

    public function test_general_certificates_can_be_attached(): void
    {
        $this->post('/register', $this->payload([
            'certificates' => [
                UploadedFile::fake()->create('teudat-bagrut.pdf', 300, 'application/pdf'),
                UploadedFile::fake()->image('teudat-zehut.jpg', 100, 100),
            ],
        ]), ['Accept' => 'application/json'])->assertOk();

        Mail::assertSent(RegistrationSubmitted::class, fn ($mail) => count($mail->extraAttachments) === 2
            && $mail->data['certificatesCount'] === 2
            && ! array_key_exists('certificates', $mail->data));
    }

    public function test_rejects_more_certificates_than_the_configured_limit(): void
    {
        $this->post('/register', $this->payload([
            'certificates' => array_map(
                fn ($i) => UploadedFile::fake()->create("cert-{$i}.pdf", 50, 'application/pdf'),
                range(1, config('registration.uploads.max_certificates') + 1),
            ),
        ]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('certificates');

        Mail::assertNothingSent();
    }

    public function test_rejects_a_single_file_over_the_size_limit(): void
    {
        $tooBigKb = config('registration.uploads.max_file_kb') + 1;

        $this->post('/register', $this->payload([
            'dischargeCertificate' => UploadedFile::fake()->create('discharge.pdf', $tooBigKb, 'application/pdf'),
        ]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('dischargeCertificate');
    }

    public function test_rejects_an_unsupported_file_type(): void
    {
        $this->post('/register', $this->payload([
            'certificates' => [UploadedFile::fake()->create('resume.exe', 50, 'application/octet-stream')],
        ]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('certificates.0');
    }

    public function test_rejects_combined_uploads_over_the_total_size_budget(): void
    {
        $maxFileKb = config('registration.uploads.max_file_kb');
        $maxCertificates = config('registration.uploads.max_certificates');
        // Each file comfortably clears the per-file cap on its own; together,
        // the maximum allowed number of them exceeds the combined budget
        // checked in RegistrationRequest::after().
        $perFileKb = $maxFileKb - 10;
        $this->assertGreaterThan(
            config('registration.uploads.max_total_kb'),
            $perFileKb * $maxCertificates,
            'Test setup assumption no longer holds - adjust perFileKb for the current config.',
        );

        $this->post('/register', $this->payload([
            'certificates' => array_map(
                fn ($i) => UploadedFile::fake()->create("cert-{$i}.pdf", $perFileKb, 'application/pdf'),
                range(1, $maxCertificates),
            ),
        ]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('certificates');
    }
}
