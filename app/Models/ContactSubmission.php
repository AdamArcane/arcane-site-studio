<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['publication_id', 'page_title', 'form_heading', 'name', 'email', 'message'])]
class ContactSubmission extends Model {}
