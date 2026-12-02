<?php
namespace Paymenter\Extensions\Others\PNCAdvancedSupport\Livewire;
use Livewire\Component;
use Livewire\WithPagination;
use App\Models\Ticket;
use Illuminate\Support\Facades\Auth;

class TicketCenter extends Component {
    use WithPagination;
    public string $search='';
    public string $subject='';
    public string $message='';
    public string $priority='medium';
    public string $department='General';
    public function updatedSearch(){ $this->resetPage(); }
    public function createTicket(){
        $this->validate(['subject'=>'required|string|max:190','message'=>'required|string|max:10000','priority'=>'required|in:low,medium,high']);
        $ticket=Ticket::create(['subject'=>$this->subject,'status'=>'open','priority'=>$this->priority,'department'=>$this->department,'user_id'=>Auth::id()]);
        $ticket->messages()->create(['user_id'=>Auth::id(),'message'=>$this->message]);
        $this->reset(['subject','message']);
        return redirect()->route('pncadvanced.ticket',$ticket->id);
    }
    public function render(){
        $tickets=Ticket::where('user_id',Auth::id())->when($this->search,fn($q)=>$q->where('subject','like','%'.$this->search.'%'))->latest()->paginate(10);
        return view('pncadvanced::livewire.ticket-center',['tickets'=>$tickets]);
    }
}
