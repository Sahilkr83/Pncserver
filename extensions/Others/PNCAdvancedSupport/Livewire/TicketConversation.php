<?php
namespace Paymenter\Extensions\Others\PNCAdvancedSupport\Livewire;
use Livewire\Component;
use App\Models\Ticket;
use Illuminate\Support\Facades\Auth;

class TicketConversation extends Component {
    public Ticket $ticket; public string $reply='';
    public function mount(Ticket $ticket){ abort_unless($ticket->user_id===Auth::id() || Auth::user()->hasPermission('admin.pncadvanced.view'),403); $this->ticket=$ticket; }
    public function sendReply(){
        $this->validate(['reply'=>'required|string|max:10000']);
        abort_unless($this->ticket->user_id===Auth::id() || Auth::user()->hasPermission('admin.pncadvanced.reply'),403);
        $this->ticket->messages()->create(['user_id'=>Auth::id(),'message'=>$this->reply]); $this->reply=''; $this->ticket->refresh();
    }
    public function render(){return view('pncadvanced::livewire.ticket-conversation');}
}
