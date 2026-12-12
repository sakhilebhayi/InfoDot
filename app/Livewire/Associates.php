<?php

namespace App\Livewire;

use App\Models\Associates as AssociatesModel;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;

/**
 * The follow button on a person's profile: follows them, or stops following them if already following, and says so.
 */
class Associates extends Component
{
    public mixed $user;

    public mixed $model;

    public function connect(): void
    {
        $connect = AssociatesModel::where('user_id', Auth::id())
            ->where('associate_id', $this->user->id)
            ->whereNull('deleted_at')
            ->first();

        if ($connect) {
            $connect->delete();
            $this->dispatch('ix-toast', text: 'You no longer follow '.($this->user->name ?? 'this person').'.', tone: 'info', label: 'Done');
        } else {
            AssociatesModel::create([
                'user_id' => Auth::id(),
                'associate_id' => $this->user->id,
            ]);
            $this->dispatch('ix-toast', text: 'You now follow '.($this->user->name ?? 'this person').'.', tone: 'ok', label: 'Done');
        }
    }

    public function render(): View
    {
        return view('livewire.associates');
    }
}
