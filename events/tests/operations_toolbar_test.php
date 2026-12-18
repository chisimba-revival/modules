<?php
/** Standalone operations toolbar test with synthetic booking contacts. */
class EventsToolbarFixture
{
    public function getObject($name,$module) { return $this; }
    public function text($key) { return $key; }
    public function url($action,$params) { return $action; }
    public function render($icon,$options) { return "<span>$icon</span>"; }
    public function show(...$args) { return '<button>Help</button>'; }
    public function page($eventBookings)
    {
        $eventService=$this;
        $eventCsrf='test';
        $eventOccurrence=['id'=>'123','capacity'=>20];
        $eventRecord=['title'=>"Grass & walk\r\nBcc: test"];
        $eventTickets=$eventReviews=[];
        ob_start();
        require dirname(__DIR__).'/templates/content/operations_tpl.php';
        return ob_get_clean();
    }
}
$view=new EventsToolbarFixture();
$row=['id'=>'1','name'=>'Test','quantity'=>1,'currency'=>'ZAR','amount_minor'=>0];
$rows=[];
foreach(['one+walk@example.org','ONE+walk@example.org','two@example.org','bad@example.org,third@example.org'] as $email) {
    $rows[]=$row+['state'=>'confirmed','email'=>$email];
}
$rows[]=$row+['state'=>'cancelled','email'=>'cancelled@example.org'];
$html=$view->page($rows);
if(!str_contains($html,'href="mailto:?bcc=ONE%2Bwalk%40example.org,two%40example.org&amp;subject=Grass%20%26%20walk%20%20Bcc%3A%20test"')
    ||!str_contains($html,'email_all (2)')||!str_contains($html,'name="csrf_token"')
    ||str_contains($view->page([]),'mailto:')) throw new RuntimeException('Unexpected toolbar');
echo "Operations toolbar passed\n";
