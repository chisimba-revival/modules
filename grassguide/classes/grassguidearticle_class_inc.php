<?php
if(empty($GLOBALS['kewl_entry_point_run']))die('No direct access');

/** Store only the article vocabulary. Build the legacy reader copy in the same pass. */
final class grassguidearticle
{
    public static function fromText(string $text): string
    {
        $html='';$list=false;
        foreach(preg_split('/\R/u',$text) as $line){
            $line=trim($line);
            $bullet=str_starts_with($line,'- ');
            if($bullet!==$list)$html.=$bullet?'<ul>':'</ul>';
            $list=$bullet;
            if($line==='')continue;
            $tag=$bullet?'li':(str_starts_with($line,'## ')?'h2':'p');
            $line=substr($line,$bullet?2:($tag==='h2'?3:0));
            $html.='<'.$tag.'>'.preg_replace('/\*([^*]+)\*/u','<em>$1</em>',htmlspecialchars($line,ENT_QUOTES,'UTF-8')).'</'.$tag.'>';
        }
        return $html.($list?'</ul>':'');
    }

    public static function format(string $html): array
    {
        $doc=new DOMDocument();
        if(!$doc->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>',
            LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING))throw new DomainException('invalid');
        [$clean,$text]=self::walk($doc->getElementsByTagName('body')->item(0));
        $text=trim(preg_replace('/\n{3,}/',"\n\n",$text));
        if(mb_strlen($text)>20000||strlen($clean)>100000)throw new DomainException('clue_long');
        return ['clue_html'=>$clean,'clue_body'=>$text];
    }

    private static function walk(DOMNode $node): array
    {
        if($node instanceof DOMText){
            $text=str_replace("\u{a0}",' ',$node->nodeValue);
            return [htmlspecialchars($text,ENT_QUOTES,'UTF-8'),$text];
        }
        if(!$node instanceof DOMElement)return ['',''];
        $tag=['b'=>'strong','i'=>'em','div'=>'p','h1'=>'h2'][$node->tagName]??$node->tagName;
        if(in_array($tag,['script','style','svg','iframe','object','template','math'],true))return ['',''];
        if($tag==='img')throw new DomainException('clue_use_picker');
        if($tag==='br')return ['<br>',"\n"];
        $html=$text='';
        foreach($node->childNodes as $child){
            [$h,$t]=self::walk($child);
            $html.=$h;
            if($tag==='tr'&&trim($t)!=='')$text.=($text===''?'':' | ').trim($t);
            else $text.=$t;
        }
        if(!in_array($tag,['p','h2','h3','h4','strong','em','ul','ol','li','table','caption','thead','tbody','tfoot','tr','th','td'],true))return [$html,$text];
        $attrs='';
        if($tag==='td'||$tag==='th'){
            foreach(['colspan','rowspan'] as $attr){
                $v=$node->getAttribute($attr);
                if(ctype_digit($v)&&(int)$v>1&&(int)$v<=100)$attrs.=' '.$attr.'="'.(int)$v.'"';
            }
        }
        $plain=match($tag){
            'h2','h3','h4'=>"\n## ".trim($text)."\n",
            'li'=>"\n- ".trim($text)."\n",
            'p','caption','tr','table'=>"\n".trim($text)."\n",
            'em'=>trim($text)===''?$text:'*'.$text.'*',
            default=>$text
        };
        if($tag==='p'&&preg_match('/^\[Photo [1-9][0-9]{0,4}\]$/D',trim($node->textContent)))
            return ['<p>'.trim($node->textContent).'</p>',"\n".trim($node->textContent)."\n"];
        return ["<$tag$attrs>$html</$tag>",$plain];
    }
}
