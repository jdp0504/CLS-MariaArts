<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Customer;

class ProfileController extends Controller
{
    public function showProfile()
    {
        if (session('role') !== 'customer') {
            return redirect('/my-login')->with('error', 'Please log in to access your profile.');
        }

        $customer = Customer::where('customerID', session('user_id'))->firstOrFail();
        return view('customer.profile', compact('customer'));
    }

    public function updateProfile(Request $request)
    {
        if (session('role') !== 'customer') {
            return redirect('/my-login')->with('error', 'Please log in to access your profile.');
        }

        $customer = Customer::where('customerID', session('user_id'))->firstOrFail();

        $request->validate([
            'customerName' => 'required|string|max:150',
            'email'        => 'required|email|max:100|unique:Customer,email,' . $customer->customerID . ',customerID',
            'phoneNumber'  => ['bail', 'required', 'string', 'max:20', 'regex:/^[0-9]+$/', function ($attribute, $value, $fail) use ($customer) {
                if (Customer::wherePhone($value)->where('customerID', '!=', $customer->customerID)->exists()) {
                    $fail('This phone number is already registered by another customer.');
                }
            }],
            'birthDate'    => 'required|date|before:today',
        ], [
            'email.unique'       => 'This email is already registered by another customer.',
            'phoneNumber.regex'  => 'Phone number must contain numbers only.',
            'email.required'     => 'Email is required.',
            'phoneNumber.required' => 'Phone number is required.',
            'birthDate.required'   => 'Birth date is required.',
        ]);

        $customer->update([
            'customerName' => $request->customerName,
            'email'        => $request->email,
            'phoneNumber'  => $request->phoneNumber,
            'birthDate'    => $request->birthDate,
        ]);

        return redirect('/customer/profile')
            ->with('success', 'Your profile has been updated successfully.');
    }
}
