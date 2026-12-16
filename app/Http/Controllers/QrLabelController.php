<?php

namespace App\Http\Controllers;

use App\Support\CurrentUser;
use App\Support\QrLabels;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Printable QR labels for registers of equipment, and the page a scanned
 * label opens.
 */
class QrLabelController extends Controller
{
    public function index(): View
    {
        $types = QrLabels::typesFor(CurrentUser::get());
        abort_if($types === [], 403);

        return view('qr-labels.index', ['types' => $types]);
    }

    public function show(string $type): View
    {
        abort_unless(isset(QrLabels::TYPES[$type]), 404);
        abort_unless(CurrentUser::get()->can(QrLabels::TYPES[$type]['can']), 403);

        return view('qr-labels.show', [
            'type' => $type,
            'label' => QrLabels::TYPES[$type]['label'],
            'items' => QrLabels::itemsOf($type),
        ]);
    }

    /**
     * What a scanned label opens: the item, if they may see its register,
     * and a way for anyone to report a fault with it.
     */
    public function scan(string $type, int $id): View
    {
        $item = QrLabels::find($type, $id);
        abort_if($item === null, 404);

        $config = QrLabels::TYPES[$type];
        $name = QrLabels::describe($type, $item);
        $user = CurrentUser::get();

        return view('qr-labels.scan', [
            'name' => $name,
            'register' => $config['label'],
            'openUrl' => $user->can($config['can']) ? route($config['route'], $item) : null,
            'reportUrl' => $user->can('tickets.create') ? route('tickets.create', [
                'subject' => Str::limit("Fault: {$name}", 150, ''),
                'category' => 'facilities',
                'description' => "Reported by scanning the QR label on {$config['label']} item {$name}.\n\nWhat’s wrong: ",
            ]) : null,
        ]);
    }
}
