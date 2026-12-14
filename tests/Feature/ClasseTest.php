<?php

namespace Tests\Feature;

use App\Models\Classe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use Tests\TestCase;

class ClasseTest extends TestCase
{
    use RefreshDatabase, MakesGraphQLRequests;

    public function test_creer_une_classe(): void
    {
        $this->graphQL('mutation { createClasse(input: { code: "L3GL", libelle: "Licence 3 GL" }) { id } }');

        $this->assertDatabaseHas('classes', ['code' => 'L3GL']);
    }

    public function test_supprimer_puis_restaurer_une_classe(): void
    {
        $classe = Classe::factory()->create();

        $this->graphQL("mutation { deleteClasse(id: {$classe->id}) { id } }");
        $this->assertSoftDeleted('classes', ['id' => $classe->id]);

        $this->graphQL("mutation { restoreClasse(id: {$classe->id}) { id } }");
        $this->assertNotSoftDeleted('classes', ['id' => $classe->id]);
    }

    public function test_un_code_supprime_peut_etre_reutilise(): void
    {
        Classe::factory()->create(['code' => 'L3GL'])->delete();

        $this->graphQL('mutation { createClasse(input: { code: "L3GL", libelle: "Licence 3 GL" }) { id } }')
            ->assertJsonPath('data.createClasse.id', fn ($id) => $id !== null);
    }
}