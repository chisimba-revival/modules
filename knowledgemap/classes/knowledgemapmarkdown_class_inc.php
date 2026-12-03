<?php
/** Readable, plain-text map outlines for review and approval. @author Derek Keats */
if (empty($GLOBALS['kewl_entry_point_run'])) die('No direct access');

class knowledgemapmarkdown extends ChisimbaObject
{
    /** Export all nodes, irrespective of their semantic role or collapsed state. */
    public function render(array $document, $detachedLabel)
    {
        $graphService = $this->getObject('knowledgemapgraphservice');
        $normal = $graphService->normalise($document);
        if (!$normal['valid']) throw new InvalidArgumentException('Invalid map outline');
        $graph = $normal['document']; $nodes = array_column($graph['nodes'], null, 'id');
        $root = $graph['rootId'];
        $notes = array_unique(array_filter([(string)($document['map']['description'] ?? ''), $nodes[$root]['description']], fn($note) => trim($note) !== ''));
        $nodes[$root]['description'] = implode("\n\n", $notes);
        $children = $graphService->outlineChildren($graph); $seen = []; $parts = [];
        $append = function ($root, $level) use (&$seen, &$parts, $nodes, $children) {
            $stack = [[$root, $level]];
            while ($stack) {
                [$id, $depth] = array_pop($stack);
                if (isset($seen[$id])) continue;
                $seen[$id] = true; $node = $nodes[$id];
                $title = $this->text(preg_replace('/\s+/u', ' ', trim($node['title'])));
                // CommonMark has six heading levels; deeper branches remain nested list items.
                $indent = str_repeat('  ', max(0, $depth - 7));
                $parts[] = $depth <= 6 ? str_repeat('#', $depth).' '.$title : $indent.'- **'.$title.'**';
                $note = trim(str_replace(["\r\n", "\r"], "\n", $node['description']));
                if ($note !== '') {
                    $lines = explode("\n", $note); $prefix = $depth > 6 ? $indent.'  ' : '';
                    $parts[] = implode("\n", array_map(fn($line) => $line === '' ? '' : $prefix.$this->text($line).'  ', $lines));
                }
                foreach (array_reverse($children[$id] ?? []) as $child) $stack[] = [$child, $depth + 1];
            }
        };
        $append($graph['rootId'], 1);
        // Retain disconnected planning material rather than silently losing it.
        $parents = []; foreach ($graph['relationships'] as $edge) if ($edge['type']==='contains') $parents[$edge['to']]=true;
        $detached = array_filter(array_keys($nodes), fn($id) => !isset($seen[$id]) && !isset($parents[$id]));
        if ($detached) {
            $parts[] = '## '.$this->text($detachedLabel);
            foreach ($detached as $id) $append($id, 3);
        }
        return implode("\n\n", $parts)."\n";
    }

    /** Plain notes must not introduce new headings, images, HTML or executable links. */
    private function text($text)
    {
        $text = str_replace(['&','<','>'], ['&amp;','&lt;','&gt;'], $text);
        return preg_replace_callback('/([\\\\`*_{}\[\]#~|!+\-.()])/u', fn($match) => chr(92).$match[0], $text);
    }

    /** Header-safe Unicode filename, with a conservative length and a fixed extension. */
    public function filename($title)
    {
        $title = trim(preg_replace('/[^\p{L}\p{N} _-]+/u', '', $title));
        return (mb_substr($title, 0, 100) ?: 'knowledge-map').'.md';
    }
}
