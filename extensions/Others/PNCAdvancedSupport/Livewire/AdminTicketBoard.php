<?php
namespace Paymenter\Extensions\Others\PNCAdvancedSupport\Livewire;
use Livewire\Component;
use Livewire\WithPagination;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AdminTicketBoard extends Component {
    use WithPagination;
    public string $search='';
    public string $status='all';
    public string $priority='all';
    public ?int $selected=null;
    public string $reply='';
    public string $note='';
    public string $newStatus='open';
    public string $newPriority='medium';
    public string $department='General';
    public string $assignee='';
    protected $queryString=['search','status','priority'];
    private function guard(string $permission='admin.pncadvanced.view'): void {
        abort_unless(Auth::check() && Auth::user()->hasPermission($permission),403);
    }
    public function openTicket(int $id): void {
        $this->guard(); $this->selected=$id;
        $t=Ticket::findOrFail($id); $meta=DB::table('pncadvanced_ticket_meta')->where('ticket_id',$id)->first();
        $this->newStatus=$meta->status??$t->status; $this->newPriority=$t->priority;
        $this->department=$meta->department??$t->department??'General'; $this->assignee=(string)($meta->assigned_to??$t->assigned_to??'');
    }
    public function updateTicket(): void {
        $this->guard('admin.pncadvanced.manage');
        $this->validate(['newStatus'=>'required|in:open,in_progress,waiting_customer,waiting_staff,on_hold,resolved,closed','newPriority'=>'required|in:low,medium,high,urgent','department'=>'required|string|max:100','assignee'=>'nullable|integer|exists:users,id']);
        $t=Ticket::findOrFail($this->selected);
        $nativeStatus=in_array($this->newStatus,['resolved','closed'])?'closed':'open';
        $t->update(['status'=>$nativeStatus,'priority'=>$this->newPriority,'department'=>$this->department,'assigned_to'=>$this->assignee?:null]);
        DB::table('pncadvanced_ticket_meta')->updateOrInsert(['ticket_id'=>$t->id],['status'=>$this->newStatus,'department'=>$this->department,'assigned_to'=>$this->assignee?:null,'updated_at'=>now(),'created_at'=>now()]);
        session()->flash('pncadv_success','Ticket updated.');
    }
    public function sendReply(): void {
        $this->guard('admin.pncadvanced.reply');
        $this->validate(['reply'=>'required|string|max:10000']);
        $t=Ticket::findOrFail($this->selected);
        $t->messages()->create(['user_id'=>Auth::id(),'message'=>$this->reply]);
        $this->reply='';
    }
    public function addNote(): void {
        $this->guard('admin.pncadvanced.manage');
        $this->validate(['note'=>'required|string|max:10000']);
        DB::table('pncadvanced_ticket_notes')->insert(['ticket_id'=>$this->selected,'user_id'=>Auth::id(),'note'=>$this->note,'created_at'=>now(),'updated_at'=>now()]);
        $this->note='';
    }
    public function render(){
        $this->guard();
        $tickets=Ticket::query()->with(['user','assignedTo'])->when($this->search,fn($q)=>$q->where(function($w){$w->where('subject','like','%'.$this->search.'%')->orWhere('id',$this->search);}))
          ->when($this->status!=='all',function($q){$ids=DB::table('pncadvanced_ticket_meta')->where('status',$this->status)->pluck('ticket_id');$q->whereIn('id',$ids);})
          ->when($this->priority!=='all',fn($q)=>$q->where('priority',$this->priority))->latest()->paginate(15);
        $users=User::query()->orderBy('name')->get(['id','name']);
        $ticket=$this->selected?Ticket::with(['user','messages.user','messages.attachments'])->find($this->selected):null;
        $notes=$this->selected?DB::table('pncadvanced_ticket_notes')->where('ticket_id',$this->selected)->latest()->get():collect();
        return view('pncadvanced::livewire.admin-ticket-board',compact('tickets','users','ticket','notes'));
    }
}
