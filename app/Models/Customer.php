<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    protected $table = 'Customer';
    protected $primaryKey = 'customerID';
    public $incrementing = false;
    protected $keyType = 'string';
    public $timestamps = false;

    protected $fillable = [
        'customerID', 'customerName', 'birthDate', 'phoneNumber',
        'referralCode', 'currentPoints', 'email', 'status', 'archivedAt',
    ];

    /**
     * Match a phone number whether or not it is written with dashes, spaces or a plus sign.
     */
    public function scopeWherePhone($query, string $phone)
    {
        $digits = preg_replace('/[^0-9]/', '', $phone);

        if ($digits === '') {
            return $query->where('phoneNumber', $phone);
        }

        $column = $query->getQuery()->getGrammar()->wrap('phoneNumber');

        return $query->whereRaw(
            "REPLACE(REPLACE(REPLACE($column, '-', ''), ' ', ''), '+', '') = ?",
            [$digits]
        );
    }
}
