<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\LoyaltyUser;
use App\Models\Customer;
use App\Models\Referral;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class RegisterController extends Controller
{
    public function showRegisterForm()
    {
        return view('register-loyalty');
    }

    public function registerCustomer(Request $request)
    {
        $request->validate([
            'customerName'  => ['bail', 'required', 'string', 'max:150', 'regex:/^(?=(?:[^A-Za-z]*[A-Za-z]){3})[A-Za-z@\/\'’\-. ]+$/u'],
            'username'      => 'required|string|max:50|unique:User,username',
            'email'         => 'required|email|max:100|unique:Customer,email',
            'phoneNumber'   => ['bail', 'required', 'string', 'max:20', 'regex:/^[0-9]{10,}$/', function ($attribute, $value, $fail) {
                if (Customer::wherePhone($value)->exists()) {
                    $fail('Customer already registered');
                }
            }],
            'birthDate'     => 'required|date|before:today',
            'password'      => 'required|min:4',
            'referral_code' => 'nullable|string|max:50|exists:Customer,referralCode',
        ], [
            'customerName.required' => 'Incomplete or Invalid Information',
            'customerName.max'      => 'Incomplete or Invalid Information',
            'customerName.regex'    => 'Incomplete or Invalid Information',
            'username.required'     => 'Incomplete or Invalid Information',
            'username.unique'       => 'Username already taken',
            'email.required'        => 'Incomplete or Invalid Information',
            'email.email'           => 'Please include an \'@\' in the email address',
            'email.unique'          => 'Customer already registered',
            'phoneNumber.required'  => 'Incomplete or Invalid Information',
            'phoneNumber.max'       => 'Incomplete or Invalid Information',
            'phoneNumber.regex'     => 'Incomplete or Invalid Information',
            'birthDate.required'    => 'Incomplete or Invalid Information',
            'birthDate.date'        => 'Incomplete or Invalid Information',
            'birthDate.before'      => 'Incomplete or Invalid Information',
            'password.required'     => 'Incomplete or Invalid Information',
            'password.min'          => 'Incomplete or Invalid Information',
            'referral_code.exists'  => 'Invalid referral code',
        ]);

        // All records are saved together: if one insert fails, none are kept.
        [$customerID, $referralCode] = DB::transaction(function () use ($request) {
            // Number from the User table, where the ID must be unique. A login can exist
            // without a Customer row, so the last Customer is not always the last ID used.
            $last = LoyaltyUser::where('userID', 'like', 'CUS%')
                ->orderByRaw('LENGTH(userID) DESC')
                ->orderBy('userID', 'desc')
                ->first();
            $num = $last ? (int) substr($last->userID, 3) + 1 : 1;
            $customerID = 'CUS' . str_pad($num, 3, '0', STR_PAD_LEFT);

            $username = $request->username;

            LoyaltyUser::create([
                'userID'      => $customerID,
                'username'    => $username,
                'role'        => 'customer',
                'createdDate' => now()->toDateString(),
                'password'    => Hash::make($request->password),
            ]);

            $referralCode = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $request->customerName), 0, 3)) . $num;

            Customer::create([
                'customerID'    => $customerID,
                'customerName'  => $request->customerName,
                'birthDate'     => $request->birthDate,
                'phoneNumber'   => $request->phoneNumber,
                'referralCode'  => $referralCode,
                'currentPoints' => 0,
                'email'         => $request->email,
                'status'        => 'active',
                'archivedAt'    => null,
            ]);

            if ($request->filled('referral_code')) {
                $referrer = Customer::where('referralCode', $request->referral_code)->first();

                $lastRef = Referral::orderBy('referralID', 'desc')->first();
                $refNum = $lastRef ? (int) substr($lastRef->referralID, 3) + 1 : 1;
                $today = now()->toDateString();

                // One row per customer who receives the 5-point bonus
                Referral::create([
                    'referralID'   => 'REF' . str_pad($refNum, 3, '0', STR_PAD_LEFT),
                    'customerID'   => $referrer->customerID,
                    'pointGranted' => 5,
                    'dateRef'      => $today,
                    'referralType' => 'referrer',
                ]);
                Referral::create([
                    'referralID'   => 'REF' . str_pad($refNum + 1, 3, '0', STR_PAD_LEFT),
                    'customerID'   => $customerID,
                    'pointGranted' => 5,
                    'dateRef'      => $today,
                    'referralType' => 'referred',
                ]);

                $referrer->increment('currentPoints', 5);

                $newCustomer = Customer::find($customerID);
                $newCustomer->increment('currentPoints', 5);
            }

            return [$customerID, $referralCode];
        });

        return redirect('/registration-success')->with([
            'customerID'    => $customerID,
            'customerName'  => $request->customerName,
            'referralCode'  => $referralCode,
            'referralUsed'  => $request->filled('referral_code'),
        ]);
    }

    public function showRegistrationSuccess()
    {
        if (!session('customerID')) {
            return redirect('/register');
        }
        return view('registration-success');
    }
}
