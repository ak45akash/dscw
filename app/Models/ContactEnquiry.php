<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContactEnquiry extends Model
{
    protected $fillable = ['name', 'email', 'phone', 'subject', 'message', 'status'];

    public function whatsappUrl(): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $this->phone);
        if (strlen($digits) === 10) {
            $digits = '91'.$digits;
        }
        if (strlen($digits) < 11) {
            return null;
        }

        return 'https://wa.me/'.$digits.'?text='.rawurlencode('Hello '.$this->name.', this is Diamond Steam Car Wash regarding your enquiry.');
    }
}
