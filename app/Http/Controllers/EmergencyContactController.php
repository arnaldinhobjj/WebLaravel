<?php

namespace App\Http\Controllers;

use App\Models\EmergencyContact;
use App\Support\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Your own emergency contacts. Only you and people who manage staff can see
 * them, on your directory page.
 */
class EmergencyContactController extends Controller
{
    public function edit(): View
    {
        return view('emergency-contacts.edit', [
            'contacts' => EmergencyContact::where('user_id', CurrentUser::get()->id)->orderBy('position')->get()->keyBy('position'),
        ]);
    }

    /**
     * Saves both contacts at once; a row left blank removes that contact.
     */
    public function update(Request $request): RedirectResponse
    {
        $rules = [];
        foreach (range(1, EmergencyContact::MAX) as $position) {
            $required = $position === 1 ? 'required' : "required_with:contacts.{$position}.name,contacts.{$position}.phone";
            $rules["contacts.{$position}.name"] = [$position === 1 ? 'required' : "required_with:contacts.{$position}.phone", 'nullable', 'string', 'max:80'];
            $rules["contacts.{$position}.relationship"] = [$required, 'nullable', 'string', 'max:40'];
            $rules["contacts.{$position}.phone"] = [$position === 1 ? 'required' : "required_with:contacts.{$position}.name", 'nullable', 'string', 'max:30', 'regex:/^[0-9+() -]{6,30}$/'];
            $rules["contacts.{$position}.alt_phone"] = ['nullable', 'string', 'max:30', 'regex:/^[0-9+() -]{6,30}$/'];
        }
        $data = $request->validate($rules, [
            'contacts.1.name.required' => 'Give at least one contact.',
            'contacts.1.phone.required' => 'Give a phone number for them.',
            'contacts.*.relationship.required' => 'Say who they are to you.',
            'contacts.*.relationship.required_with' => 'Say who they are to you.',
            'contacts.*.phone.regex' => 'Use digits, spaces, + and brackets only.',
            'contacts.*.alt_phone.regex' => 'Use digits, spaces, + and brackets only.',
        ]);

        $me = CurrentUser::get();
        DB::connection(config('fortvale.connections.people'))->transaction(function () use ($data, $me): void {
            EmergencyContact::where('user_id', $me->id)->delete();
            foreach ($data['contacts'] as $position => $contact) {
                if (blank($contact['name'] ?? null)) {
                    continue;
                }
                EmergencyContact::create(['user_id' => $me->id, 'position' => (int) $position] + array_map(fn ($value) => blank($value) ? null : $value, $contact));
            }
        });

        return redirect()->route('emergency-contacts.edit')->with('status', 'Emergency contacts saved.');
    }
}
