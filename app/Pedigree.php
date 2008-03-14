<?php

class Pedigree
{
    /**
     * Validate proposed parents against the supplied animals and ancestry.
     */
    public static function validateParents($animalId, $sireId, $damId, $animals)
    {
        $errors = array();
        $parents = array(
            array('id' => $sireId, 'name' => 'Sire', 'sex' => 'M'),
            array('id' => $damId, 'name' => 'Dam', 'sex' => 'F')
        );

        if (!empty($sireId) && !empty($damId)) {
            $sireKey = array($sireId => true);
            if (array_key_exists($damId, $sireKey)) {
                $errors[] = 'Sire and dam must be different animals.';
            }
        }

        foreach ($parents as $parent) {
            $parentId = $parent['id'];
            if (empty($parentId)) {
                continue;
            }

            $animalKey = array($animalId => true);
            if (array_key_exists($parentId, $animalKey)) {
                $errors[] = $parent['name'] . ' cannot be the animal itself.';
                continue;
            }

            if (!array_key_exists($parentId, $animals)) {
                $errors[] = $parent['name'] . ' is not a known animal.';
                continue;
            }

            if (!isset($animals[$parentId]['sex']) ||
                $animals[$parentId]['sex'] !== $parent['sex']) {
                $errors[] = $parent['name'] . ' has an incorrect sex.';
            }

            // Track the current path separately from nodes already checked.
            $visiting = array();
            $visited = array();
            if (self::hasAncestryCycle($parentId, $animalKey, $animals, $visiting, $visited)) {
                $errors[] = $parent['name'] . ' would create or inherit a cycle in ancestry.';
            }
        }

        return $errors;
    }

    private static function hasAncestryCycle($id, $animalKey, $animals, &$visiting, &$visited)
    {
        if (empty($id)) {
            return false;
        }
        if (array_key_exists($id, $animalKey) || isset($visiting[$id])) {
            return true;
        }
        if (isset($visited[$id]) || !array_key_exists($id, $animals)) {
            return false;
        }

        $visiting[$id] = true;
        $row = $animals[$id];
        $sireId = isset($row['sire_id']) ? $row['sire_id'] : null;
        $damId = isset($row['dam_id']) ? $row['dam_id'] : null;
        if (self::hasAncestryCycle($sireId, $animalKey, $animals, $visiting, $visited) ||
            self::hasAncestryCycle($damId, $animalKey, $animals, $visiting, $visited)) {
            return true;
        }
        unset($visiting[$id]);
        $visited[$id] = true;
        return false;
    }

    /**
     * Build a tree with up to $generations ancestor levels beyond the root.
     * A repeated animal on the current ancestry path is returned as null.
     */
    public static function buildTree($animalId, $animals, $generations)
    {
        $path = array();
        return self::buildTreeNode($animalId, $animals, (int) $generations, $path);
    }

    private static function buildTreeNode($id, $animals, $generations, &$path)
    {
        if (empty($id) || !array_key_exists($id, $animals) || isset($path[$id])) {
            return null;
        }

        $row = $animals[$id];
        $node = array('animal' => $row, 'sire' => null, 'dam' => null);
        if ($generations <= 0) {
            return $node;
        }

        $path[$id] = true;
        $sireId = isset($row['sire_id']) ? $row['sire_id'] : null;
        $damId = isset($row['dam_id']) ? $row['dam_id'] : null;
        $node['sire'] = self::buildTreeNode($sireId, $animals, $generations - 1, $path);
        $node['dam'] = self::buildTreeNode($damId, $animals, $generations - 1, $path);
        unset($path[$id]);

        return $node;
    }
}
