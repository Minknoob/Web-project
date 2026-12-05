<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;

use App\Models\UserPreference;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** TV1 – User Preferences: cỡ chữ, màu note, giao diện sáng/tối (lưu theo tài khoản). */
class PreferenceController extends Controller
{
    public function edit(Request $request)
    {
        return view('preferences.edit', [
            'values'    => $request->user()->preferenceValues(),
            'fontSizes' => UserPreference::FONT_SIZES,
            'colors'    => UserPreference::COLORS,
        ]);
    }

    public function update(Request $request)
    {
        // `sometimes`: nút đổi sáng/tối trên thanh trên cùng chỉ gửi mỗi `theme`
        $data = $request->validate([
            'font_size'  => ['sometimes', 'required', Rule::in(array_keys(UserPreference::FONT_SIZES))],
            'note_color' => ['sometimes', 'required', Rule::in(array_keys(UserPreference::COLORS))],
            'theme'      => ['sometimes', 'required', Rule::in(UserPreference::THEMES)],
        ], [
            'font_size.in'  => 'Invalid font size.',
            'note_color.in' => 'Invalid note color.',
            'theme.in'      => 'Invalid theme.',
        ]);

        $user = $request->user();
        $values = array_merge($user->preferenceValues(), $data);

        $user->preference()->updateOrCreate(['user_id' => $user->id], $values);

        if ($request->expectsJson()) {
            return response()->json($values);
        }

        return redirect()->route('preferences.edit')->with('success', 'Preferences saved.');
    }
}
