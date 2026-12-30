<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\LoyaltyUser;
use App\Models\Referral;

/** UCD200 – Register Loyalty Account */
class RegistrationTest extends LoyaltyTestCase
{
    public function test_customer_registers_with_zero_points_and_referral_code(): void
    {
        $this->post('/register', $this->validRegistration())
            ->assertRedirect('/registration-success');

        $customer = Customer::where('email', 'jeremy@test.com')->first();
        $this->assertNotNull($customer);
        $this->assertSame('CUS004', $customer->customerID);
        $this->assertSame(0, (int) $customer->currentPoints);
        $this->assertSame('active', $customer->status);
        $this->assertNotEmpty($customer->referralCode);
        $this->assertDatabaseHas('User', ['userID' => 'CUS004', 'username' => 'jeremytest', 'role' => 'customer']);
    }

    public function test_phone_number_is_required(): void
    {
        $this->post('/register', $this->validRegistration(['phoneNumber' => '']))
            ->assertSessionHasErrors(['phoneNumber' => 'Incomplete or Invalid Information']);
        $this->assertDatabaseMissing('Customer', ['email' => 'jeremy@test.com']);
    }

    public function test_birth_date_is_required(): void
    {
        $this->post('/register', $this->validRegistration(['birthDate' => '']))
            ->assertSessionHasErrors(['birthDate' => 'Incomplete or Invalid Information']);
    }

    public function test_email_without_at_sign_is_rejected(): void
    {
        $this->post('/register', $this->validRegistration(['email' => 'jeremytest.com']))
            ->assertSessionHasErrors(['email' => "Please include an '@' in the email address"]);
    }

    public function test_duplicate_phone_number_is_rejected(): void
    {
        $this->post('/register', $this->validRegistration(['phoneNumber' => '0123456789'])) // stored as 012-3456789
            ->assertSessionHasErrors(['phoneNumber' => 'Customer already registered']);
    }

    public function test_duplicate_email_is_rejected(): void
    {
        $this->post('/register', $this->validRegistration(['email' => 'alice@email.com']))
            ->assertSessionHasErrors(['email' => 'Customer already registered']);
    }

    public function test_referral_gives_both_customers_five_points_and_records_both(): void
    {
        $this->post('/register', $this->validRegistration(['referral_code' => 'ALICE01']))
            ->assertRedirect('/registration-success');

        $this->assertSame(155, (int) Customer::find('CUS001')->currentPoints); // 150 + 5
        $this->assertSame(5, (int) Customer::find('CUS004')->currentPoints);

        $this->assertDatabaseHas('Referral', ['customerID' => 'CUS001', 'referralType' => 'referrer', 'pointGranted' => 5]);
        $this->assertDatabaseHas('Referral', ['customerID' => 'CUS004', 'referralType' => 'referred', 'pointGranted' => 5]);
        $this->assertSame(2, Referral::count());
    }

    public function test_invalid_referral_code_is_rejected(): void
    {
        $this->post('/register', $this->validRegistration(['referral_code' => 'NOPE99']))
            ->assertSessionHasErrors(['referral_code' => 'Invalid referral code']);
    }

    public function test_phone_number_must_be_10_to_20_digits(): void
    {
        foreach (['syasya', '011-1112222', '011111222', str_repeat('1', 21)] as $phone) {
            $this->post('/register', $this->validRegistration(['phoneNumber' => $phone]))
                ->assertSessionHasErrors(['phoneNumber' => 'Incomplete or Invalid Information']);
        }
        $this->assertDatabaseMissing('Customer', ['email' => 'jeremy@test.com']);
    }

    public function test_invalid_full_names_are_rejected(): void
    {
        foreach (['Al', 'Jeremy123', 'Jeremy!', '@/-.'] as $name) {
            $this->post('/register', $this->validRegistration(['customerName' => $name]))
                ->assertSessionHasErrors(['customerName' => 'Incomplete or Invalid Information']);
        }
    }

    public function test_name_symbols_are_accepted_but_left_out_of_referral_code(): void
    {
        $this->post('/register', $this->validRegistration(['customerName' => "A/L Nur'ain Abdul-Rahman"]))
            ->assertRedirect('/registration-success');

        $this->assertStringStartsWith('ALN', Customer::where('email', 'jeremy@test.com')->first()->referralCode);
    }

    public function test_registration_skips_an_id_used_by_a_login_without_a_customer_record(): void
    {
        $this->createLogin('CUS004');

        $this->post('/register', $this->validRegistration())
            ->assertRedirect('/registration-success')
            ->assertSessionHas('customerID', 'CUS005');

        $this->assertDatabaseHas('User', ['userID' => 'CUS004', 'username' => 'login-CUS004']);
        $this->assertDatabaseHas('Customer', ['customerID' => 'CUS005', 'email' => 'jeremy@test.com']);
    }

    public function test_customer_ids_continue_past_999(): void
    {
        $this->createLogin('CUS999');
        $this->createLogin('CUS1000');

        $this->post('/register', $this->validRegistration())
            ->assertSessionHas('customerID', 'CUS1001');
    }

    public function test_failed_registration_leaves_no_login_behind(): void
    {
        Customer::creating(fn () => throw new \RuntimeException('Simulated failure'));

        $this->post('/register', $this->validRegistration())->assertStatus(500);

        $this->assertDatabaseMissing('User', ['username' => 'jeremytest']);
    }

    private function createLogin(string $userID): void
    {
        LoyaltyUser::create([
            'userID'      => $userID,
            'username'    => "login-$userID",
            'role'        => 'customer',
            'createdDate' => '2026-12-30',
            'password'    => 'not-used',
        ]);
    }
}
