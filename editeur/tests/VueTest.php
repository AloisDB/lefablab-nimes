<?php
// Frame of the editor's own pages: the list of pages the page editor can open, under the titles the bureau sets.
use PHPUnit\Framework\Attributes\CoversFunction;

require_once __DIR__ . '/../lib/vue.php';

#[CoversFunction('pages_du_site')]
final class VueTest extends \PHPUnit\Framework\TestCase {
    public function test_a_page_is_listed_under_the_title_set_in_the_page_editor(): void {
        $contenu = dossier_temporaire();
        mkdir($contenu . '/pages');
        $racines = ['zz-nouvelle' => ['titre' => ' '], 'le-lieu' => ['titre' => " Le lieu, l'équipe "], 'accueil' => ['description' => 'Un atelier']];
        foreach ($racines as $id => $props) {
            file_put_contents("$contenu/pages/$id.json", json_encode(['root' => ['props' => $props], 'content' => []]));
        }
        // Menu order first, then the others; without a title of its own, a page keeps its usual name, else its id.
        $this->assertSame(['accueil' => 'Accueil', 'le-lieu' => "Le lieu, l'équipe", 'zz-nouvelle' => 'zz-nouvelle'],
            pages_du_site($contenu));
    }

    public function test_the_usual_titles_and_their_order_are_those_of_the_site(): void {
        // On one line or several: a formatter may cut the entries of PAGES.
        preg_match_all('~\{\s*id:\s*"([^"]+)",\s*titre:\s*"([^"]+)"~', (string) file_get_contents(__DIR__ . '/../../src/data/pages.ts'), $pages);
        $this->assertNotEmpty($pages[1], 'PAGES introuvable dans src/data/pages.ts');
        $this->assertSame(array_combine($pages[1], $pages[2]), PAGES_DU_SITE, 'src/data/pages.ts (PAGES) and PAGES_DU_SITE');
    }
}
