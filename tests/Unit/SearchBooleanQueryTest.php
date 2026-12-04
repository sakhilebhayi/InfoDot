<?php

namespace Tests\Unit;

use App\Livewire\Search;
use PHPUnit\Framework\TestCase;

/** The header search asks MySQL's FULLTEXT index only for words it can hold, and never passes operators through. */
class SearchBooleanQueryTest extends TestCase
{
    public function test_words_become_required_prefixes(): void
    {
        $this->assertSame('+pay* +slip*', Search::booleanFor('pay slip'));
        $this->assertSame('+Invoice*', Search::booleanFor('Invoice'));
    }

    public function test_operators_and_punctuation_cannot_reach_the_index(): void
    {
        $this->assertSame('+leave* +policy*', Search::booleanFor('leave -policy* "policy" (leave)'));
        $this->assertSame('+hello* +world*', Search::booleanFor('+hello ~world'));
    }

    public function test_a_word_under_three_letters_or_too_many_words_falls_back_to_the_plain_match(): void
    {
        $this->assertNull(Search::booleanFor('hr'));
        $this->assertNull(Search::booleanFor('leave of absence is hr'));
        $this->assertNull(Search::booleanFor('one two three four five six seven'));
        $this->assertNull(Search::booleanFor('   '));
    }
}
