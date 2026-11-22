<?php

namespace M44\Helpers;

use M44\Scenario;
use M44\Managers\Players;
use M44\Core\Globals;
use M44\Managers\Units;


abstract class Utils extends \APP_DbObject
{
  public static function filter(&$data, $filter)
  {
    $data = array_values(array_filter($data, $filter));
  }

  public static function die($args = null)
  {
    throw new \BgaVisibleSystemException(json_encode($args));
  }

  public static function diff(&$data, $arr)
  {
    $data = array_values(array_diff($data, $arr));
  }

  public static function shuffle_assoc(&$array)
  {
    $keys = array_keys($array);
    shuffle($keys);

    foreach ($keys as $key) {
      $new[$key] = $array[$key];
    }

    $array = $new;
    return true;
  }

  public static function array_usearch($array, $test)
  {
    $found = false;
    $iterator = new \ArrayIterator($array);

    while ($found === false && $iterator->valid()) {
      if ($test($iterator->current())) {
        $found = $iterator->key();
      }
      $iterator->next();
    }

    return $found;
  }

  public static function searchCell($cells, $x, $y = null)
  {
    if ($y === null) {
      $y = $x['y'];
      $x = $x['x'];
    }

    return self::array_usearch($cells, function ($cell) use ($x, $y) {
      return $cell['x'] == $x && $cell['y'] == $y;
    });
  }

  public static function filterCells(&$cells, $fCells)
  {
    self::filter($cells, function ($cell) use ($fCells) {
      foreach ($fCells as $node) {
        if ($node['x'] == $cell['x'] && $node['y'] == $cell['y']) {
          return true;
        }
      }
      return false;
    });
  }

  public static function privatise($data, $pId = null)
  {
    $key = $pId ?? 'active';
    return [
      '_private' => [
        $key => $data,
      ],
    ];
  }

  /**
   * This function is just used to remove some informations UI-useless information before sending to front in args
   */
  public static function clearPaths(&$units, $clearPaths = true)
  {
    if (!$clearPaths || empty($units)) {
      return;
    }

    foreach ($units as &$cells) {
      foreach ($cells as &$cell) {
        unset($cell['paths']);
      }
    }
  }

  public static function computeCoords($x, $y = null)
  {
    if (!is_array($x)) {
      $x = ['x' => $x, 'y' => $y];
    }

    $height = Scenario::getMode() == BREAKTHROUGH_DECK ? 17 : 9;
    
    if ($x['x'] == -1) {
      return '';
    }
    // capital
    if ($x['x'] % 2 == 0) {
      return strtoupper(alphabet[$x['x'] / 2]) . ($height - $x['y']);
    } else {
      return alphabet[($x['x'] - 1) / 2] . ($height - $x['y']);
    }
  }

  public static function revertCoords($coord)
  {
    $xy = ['x' => substr($coord, 0, 1), 'y' => substr($coord, 1)];

    $v = \array_search($xy['x'], alphabet);
    if ($v === false) {
      $v = \array_search(mb_strtolower($xy['x']), alphabet);
      $xy['x'] = $v * 2;
    } else {
      $xy['x'] = $v * 2 + 1;
    }

    $height = Scenario::getMode() == BREAKTHROUGH_DECK ? 17 : 9;
    $xy['y'] = $height - $xy['y'];
    return $xy;
  }

  public static function getSubSectionName(int $subSectionId)
  {
    $player = Players::getActive();
    $scenario = Globals::getScenario();
    $mode = Scenario::getMode();
    $sidePlayer1 = isset($scenario['game_info']['side_player1']) ? $scenario['game_info']['side_player1'] : 'AXIS';
    $flipped = $sidePlayer1 == $player->getTeam()->getId() ;
  

    $subSections = $flipped ? 
      [ 
      0 => clienttranslate('Right Right'),
      1 => clienttranslate('Right Left'),
      2 => clienttranslate('Center Right'), 
      3 => clienttranslate('Center Left'), 
      4 => clienttranslate('Left Right'), 
      5 => clienttranslate('Left Left'),
      6 => clienttranslate('Chief commander'),
      ]
      :
     [ 
      0 => clienttranslate('Left Left'),
      1 => clienttranslate('Left Right'),
      2 => clienttranslate('Center Left'), 
      3 => clienttranslate('Center Right'), 
      4 => clienttranslate('Right Left'), 
      5 => clienttranslate('Right Right'),
      6 => clienttranslate('Chief commander'),
      ];
    return $subSections[$subSectionId];
  }

  public static function getSubsections($x)
  {
    // return an array with the subsection from the x coordinate of the cell or the unit
    $subSections = [];
    if (Globals::isOverlord()) {
      $mode = Scenario::getMode();
      $sections = Units::$subSections[$mode];
      for ($i = 0; $i < 6; $i++) {
        if ($x >= $sections[$i] && $x <= $sections[$i + 1]) {
          $subSections[] = $i;
        }
      }
    }
    
    return $subSections;
  }
}
