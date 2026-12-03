<?php
/** Markdown outline behaviour, plain-text safety and complete node coverage. @author Derek Keats */
$GLOBALS['kewl_entry_point_run']=true;
class ChisimbaObject { public function getObject($name,$module=null){return new knowledgemapgraphservice();} }
class controller extends ChisimbaObject {}
require __DIR__.'/../classes/knowledgemapgraphservice_class_inc.php';
require __DIR__.'/../classes/knowledgemapmarkdown_class_inc.php';
function verify($ok,$message){if(!$ok)throw new RuntimeException($message);echo "PASS: $message\n";}
$nodes=[];$edges=[];
foreach ([['root',null,'Savanna reptiles','Centre note'],['a','root','Right first','Two benefits.\n\nTwo drawbacks.'],['b','root','Left top',''],['c','root','Right second',''],['d','root','Left bottom',''],['child','a','Habitats','Under rocks'],['detached',null,'Planning','Retain this note']] as $i=>[$id,$parent,$title,$note]) {
 $nodes[]=['id'=>$id,'title'=>$title,'description'=>str_replace('\\n',"\n",$note),'type'=>'standard','presentation'=>['side'=>in_array($id,['b','d'])?'left':'right','collapsed'=>true]];
 if($parent)$edges[]=['id'=>'edge-'.$id,'type'=>'contains','from'=>$parent,'to'=>$id,'order'=>$i];
}
$doc=['rootId'=>'root','map'=>['description'=>'Purpose for approval'],'nodes'=>$nodes,'relationships'=>$edges];$before=serialize($doc);$export=new knowledgemapmarkdown();$text=$export->render($doc,'Unconnected nodes');
verify(str_starts_with($text,"# Savanna reptiles\n\nPurpose for approval  \n\nCentre note"),'centre title, map purpose and distinct centre note retained');
verify(strpos($text,'## Right first')<strpos($text,'## Right second')&&strpos($text,'## Right second')<strpos($text,'## Left bottom')&&strpos($text,'## Left bottom')<strpos($text,'## Left top'),'clockwise chapter order matches existing course outline');
verify(str_contains($text,"### Habitats\n\nUnder rocks"),'child heading and note in its section, including collapsed branches');
verify(str_contains($text,"Two benefits\\.  \n\nTwo drawbacks\\."),'paragraphs preserved without accidental Markdown syntax');
verify(str_contains($text,"## Unconnected nodes\n\n### Planning\n\nRetain this note"),'disconnected planning material retained');
verify(serialize($doc)===$before,'export never changes source graph or presentation');
$doc['nodes'][0]['title']="A # heading\nwith *stars* & <script>";$doc['nodes'][1]['description']="# Not a heading\n![image](https://example.org)\n<script>alert(1)</script>";
$text=$export->render($doc,'Unconnected nodes');
verify(str_contains($text,'# A \\# heading with \\*stars\\* &amp; &lt;script&gt;')&&!str_contains($text,'<script>')&&str_contains($text,'\\!\\[image\\]'),'literal titles/notes cannot inject headings, images or raw HTML');
verify(!str_contains($export->filename("../../坏\r\n\"name"),'/')&&str_ends_with($export->filename(''),'knowledge-map.md'),'safe Unicode filenames and empty fallback');
$deep=['rootId'=>'n1','nodes'=>[],'relationships'=>[]];
for($i=1;$i<=9;$i++){$deep['nodes'][]=['id'=>'n'.$i,'title'=>'Level '.$i,'description'=>'Note '.$i,'presentation'=>[]];if($i>1)$deep['relationships'][]=['id'=>'e'.$i,'type'=>'contains','from'=>'n'.($i-1),'to'=>'n'.$i,'order'=>0];}
$text=$export->render($deep,'Unconnected nodes');verify(str_contains($text,"###### Level 6")&&str_contains($text,"- **Level 7**\n\n  Note 7")&&str_contains($text,"  - **Level 8**"),'deep hierarchy uses valid nested lists after six headings');
$deep['relationships'][]=['id'=>'bad','type'=>'contains','from'=>'n9','to'=>'n1','order'=>0];try{$export->render($deep,'Unconnected nodes');throw new LogicException('Cycle accepted');}catch(InvalidArgumentException $e){echo "PASS: invalid cyclic maps rejected\n";}
