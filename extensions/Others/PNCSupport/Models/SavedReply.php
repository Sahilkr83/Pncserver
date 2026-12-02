<?php

namespace Paymenter\Extensions\Others\PNCSupport\Models;

use Illuminate\Database\Eloquent\Model;

class SavedReply extends Model
{
    protected $table = 'pncsupport_saved_replies';

    protected $fillable = ['category', 'title', 'body', 'created_by'];
}
