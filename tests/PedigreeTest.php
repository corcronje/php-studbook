<?php

require_once dirname(__FILE__) . '/../app/Pedigree.php';

class PedigreeTest extends PHPUnit_Framework_TestCase
{
    private function animals()
    {
        return array(
            1 => array('id' => 1, 'sire_id' => 2, 'dam_id' => 3, 'sex' => 'M'),
            2 => array('id' => 2, 'sire_id' => null, 'dam_id' => null, 'sex' => 'M'),
            3 => array('id' => 3, 'sire_id' => null, 'dam_id' => null, 'sex' => 'F')
        );
    }

    public function testValidAndMissingParents()
    {
        $animals = $this->animals();
        $this->assertEquals(array(), Pedigree::validateParents(1, 2, 3, $animals));
        $this->assertEquals(array(), Pedigree::validateParents(1, null, '', $animals));
        $this->assertContains('Sire is not a known animal.',
            Pedigree::validateParents(1, 99, null, $animals));
    }

    public function testInvalidSexDuplicateAndSelfParent()
    {
        $animals = $this->animals();
        $errors = Pedigree::validateParents(1, 3, 3, $animals);
        $this->assertContains('Sire and dam must be different animals.', $errors);
        $this->assertContains('Sire has an incorrect sex.', $errors);
        $this->assertContains('Sire cannot be the animal itself.',
            Pedigree::validateParents(1, 1, null, $animals));
    }

    public function testCyclicAncestryIsRejected()
    {
        $animals = $this->animals();
        $animals[2]['sire_id'] = 1;
        $this->assertContains('Sire would create or inherit a cycle in ancestry.',
            Pedigree::validateParents(1, 2, null, $animals));

        $animals[2]['sire_id'] = 3;
        $animals[3]['dam_id'] = 2;
        $this->assertContains('Sire would create or inherit a cycle in ancestry.',
            Pedigree::validateParents(1, 2, null, $animals));
    }

    public function testTreeHonorsDepthAndMissingNodes()
    {
        $animals = $this->animals();
        $this->assertNull(Pedigree::buildTree(99, $animals, 2));
        $tree = Pedigree::buildTree(1, $animals, 0);
        $this->assertEquals($animals[1], $tree['animal']);
        $this->assertNull($tree['sire']);
        $tree = Pedigree::buildTree(1, $animals, 1);
        $this->assertEquals($animals[2], $tree['sire']['animal']);
        $this->assertEquals($animals[3], $tree['dam']['animal']);
        $this->assertNull($tree['sire']['sire']);
    }

    public function testTreeStopsCyclesButKeepsSharedAncestors()
    {
        $animals = $this->animals();
        $animals[2]['sire_id'] = 1;
        $animals[3]['sire_id'] = 2;
        $tree = Pedigree::buildTree(1, $animals, 4);
        $this->assertNull($tree['sire']['sire']);
        $this->assertEquals($animals[2], $tree['dam']['sire']['animal']);
        $this->assertNull($tree['dam']['sire']['sire']);
    }
}
