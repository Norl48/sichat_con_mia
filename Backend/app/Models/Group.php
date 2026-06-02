<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Group extends Model
{
    use HasFactory;
    protected $table = 'groups';

    
    protected $fillable = [
        'name',
        'deleted_at',
        'created_at',
        'updated_at',
    ];

    
    public $timestamps = true;

   
    protected $dates = ['deleted_at'];

   
    public function contacts()
    {
        return $this->belongsToMany(Contact::class, 'groups_contacts', 'group_id', 'contact_id');
    }

    public function delete()
    {
        
        $this->contacts()->detach();

       
        return parent::delete();
    }
}
