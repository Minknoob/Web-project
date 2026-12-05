<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserPreference extends Model
{
    /** key => nhãn hiển thị */
    public const FONT_SIZES = ['small' => 'Small', 'medium' => 'Medium', 'large' => 'Large'];

    /** key => nhãn hiển thị (màu thật được định nghĩa trong social.scss) */
    public const COLORS = [
        'default' => 'Default',
        'blue'    => 'Blue',
        'green'   => 'Green',
        'yellow'  => 'Yellow',
        'rose'    => 'Pink',
        'purple'  => 'Purple',
    ];

    public const THEMES = ['light', 'dark'];

    public const DEFAULTS = ['font_size' => 'medium', 'note_color' => 'default', 'theme' => 'dark'];

    protected $fillable = ['user_id', 'font_size', 'note_color', 'theme'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
