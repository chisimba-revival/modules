<?php
require dirname(__DIR__).'/scripts/field_cards.php';
function checkCard($ok){if(!$ok)throw new Exception('Field card test failed');}
$rows=[['scientific_name'=>'Grass one','description'=>'Soft sheaths.   Red tips. Flat leaves.','private'=>'secret','key_features'=>'original'],
       ['scientific_name'=>'Grass two','description'=>'Rigid sheaths.']];
$t=GrassFieldCard::evidence($rows,'Grass one');
$p=GrassFieldCard::evidence($rows,'Grass two');
$ai=new class {
    public function isAvailable(){return true;}
    public function execute($r){
        checkCard($r['consumer']==='grassguide'&&!str_contains(json_encode($r['input']),'secret')&&!str_contains(json_encode($r['input']),'original'));
        return ['ok'=>true,'data'=>['checks'=>[
            ['text'=>'Soft sheaths, unlike Grass two.','quote'=>'Soft sheaths','peer_quote'=>'Rigid sheaths'],
            ['text'=>'Red tips.','quote'=>'Red tips','peer_quote'=>''],
            ['text'=>'Flat leaves.','quote'=>'Flat leaves','peer_quote'=>'']]]];
    }
};
$c=GrassFieldCard::generate($ai,$t,$p);
$r=GrassFieldCard::review($t,$p,$c);
checkCard($r['status']==='needs_review'&&$r['current']==='original'&&count($r['evidence'][0])===2);
checkCard(GrassFieldCard::review($t,$p,[])['status']==='needs_evidence');
foreach([array_merge($c,$c),[$c[0],$c[0]],[['quote'=>'made up fact']+$c[1]],[['peer_quote'=>'']+$c[0]],[['text'=>"Two\nlines"]+$c[1]]] as $bad){
    try{GrassFieldCard::review($t,$p,$bad);throw new Exception('Accepted invalid draft');}catch(DomainException $e){}
}
echo "PASS field card review, evidence, scope and abstention\n";
foreach([
    ['open','whorled at most nodes','most nodes'],
    ['open','whorled at lower nodes','lower nodes'],
    ['open','not whorled','none'],
    ['open, or contracted','not whorled, or whorled at lower nodes','none or lower nodes'],
    ['open','ascending','unknown'],
    ['spiciform','ascending','not applicable']
] as [$head,$branches,$expected]){
    $traits=GrassFieldCard::traits(['description'=>"Panicle $head; linear. Primary panicle branches $branches. Panicle branches bearded in axils."]);
    checkCard($traits['whorls']===$expected && $traits['palea']==='unknown');
}
foreach(['ciliate'=>'hair fringe','ciliolate'=>'minute fringe','eciliate'=>'no fringe'] as $word=>$expected){
    checkCard(GrassFieldCard::traits(['description'=>"Palea keels tuberculate; $word."])['palea']===$expected.' on palea keels');
}
checkCard(GrassFieldCard::traits([],['digitate'])['whorls']==='not applicable');
checkCard(GrassFieldCard::traits([])['whorls']==='unknown');
echo "PASS head shape, whorl position, variable and unknown states, palea hairs and exclusions\n";
$v=GrassFieldCard::evidence([['scientific_name'=>'Eragrostis viscosa','heads'=>['open_panicle']]],'Eragrostis viscosa');
checkCard(str_contains($v['lead_cue'],'pinkish'));
checkCard(in_array('Restore the field observation in the first line',GrassFieldCard::review($v,null,[])['review_flags'],true));
$line=['text'=>'Look for many pinkish open panicles.','quote'=>$v['lead_cue'],'peer_quote'=>''];
checkCard(!in_array('Restore the field observation in the first line',GrassFieldCard::review($v,null,[$line])['review_flags'],true));
echo "PASS editorial lead cue and omission flag\n";
