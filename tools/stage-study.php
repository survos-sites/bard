<?php

declare(strict_types=1);

// Local research only. Replay explicit cues in document order, as in FolgerHS.
// Usage: php tools/stage-study.php [comedyerrors hamlet ...]
$base = __DIR__.'/../resources/dracor';
$dir = __DIR__.'/../var/stage';
if (!is_dir($dir)) {
    mkdir($dir, 0755, true);
}
$manifest = json_decode(file_get_contents("$base/index.json"), true, flags: JSON_THROW_ON_ERROR);
$totals = [];
foreach (array_slice($argv, 1) ?: array_keys($manifest['plays']) as $id) {
    $slug = $manifest['plays'][$id]['slug'] ?? throw new InvalidArgumentException($id);
    $doc = new DOMDocument();
    $doc->loadXML(gzdecode(file_get_contents("$base/$id.xml.gz")), LIBXML_NONET);
    $xp = new DOMXPath($doc);
    $xp->registerNamespace('t', 'http://www.tei-c.org/ns/1.0');
    $title = $xp->evaluate('string(//t:titleStmt/t:title[1])');
    $scene = 'Opening';
    $events = $present = [];
    $stats = array_fill_keys(['entrance','exit','untargeted','speech','multi','unmatched','with_location','business','nested'], 0);
    foreach ($xp->query('//t:body//t:div | //t:body//t:stage | //t:body//t:sp') as $node) {
        $type = $node->getAttribute('type') ?: 'direction';
        if ('div' === $node->localName) {
            $act = $xp->evaluate('string(ancestor::t:div[@type="act"][1]/@n)', $node);
            $scene = trim(($act ? "Act $act · " : '').ucfirst($type).' '.$node->getAttribute('n'));
            continue;
        }
        $who = preg_split('/[\s#]+/', $node->getAttribute('who'), flags: PREG_SPLIT_NO_EMPTY);
        $ref = $node->getAttribute('xml:id');
        $missing = [];
        $location = "";
        if ('sp' === $node->localName) {
            $type = 'speech';
            // A preview at speech start, never dialogue for a performance or a timing cue.
            $text = '';
            foreach ($xp->query('.//text()[not(ancestor::t:speaker or ancestor::t:stage or ancestor::t:note)]', $node) as $part) {
                $text .= $part->nodeValue;
                if (mb_strlen(trim($text)) > 180) {
                    break;
                }
            }
            $text = mb_strimwidth(trim(preg_replace('/\s+/u', ' ', $text)), 0, 160, '…');
            $missing = array_values(array_diff($who, array_keys($present)));
            $location = trim($xp->evaluate('string(.//t:stage[@type="location"][1])', $node), " ,\t\n\r");
            $stats['with_location'] += (int) ((!$who || $missing) && $location !== '');
            $stats['multi'] += (int) (count($who) > 1);
            $stats['unmatched'] += (int) (!$who || $missing);
        } else {
            $text = trim(preg_replace('/\s+/u', ' ', $node->textContent));
            $stats['nested'] += (int) $xp->evaluate('boolean(ancestor::t:sp)', $node);
            if (in_array($type, ['entrance', 'exit'], true)) {
                $stats['untargeted'] += (int) !$who;
                foreach ($who as $person) {
                    if ('entrance' === $type) {
                        $present[$person] = true;
                    } else {
                        unset($present[$person]);
                    }
                }
            }
        }
        if (isset($stats[$type])) {
            ++$stats[$type];
        }
        $events[] = compact('scene','ref','type','who','text','missing','location') + ['cast' => array_keys($present)];
    }
    $data = json_encode(compact('title','slug','events'), JSON_HEX_TAG | JSON_THROW_ON_ERROR);
    file_put_contents("$dir/$id.html", str_replace('/*DATA*/', $data, file_get_contents(__DIR__.'/stage-study.html')));
    if (!$totals) {
        echo "work\t".implode("\t", array_keys($stats))."\n";
    }
    echo "$id\t".implode("\t", $stats)."\n";
    foreach ($stats as $key => $value) {
        $totals[$key] = ($totals[$key] ?? 0) + $value;
    }
}
echo "total\t".implode("\t", $totals)."\n";
