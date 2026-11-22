<?php

namespace M44\States;

use M44\Core\Globals;
use M44\Core\Notifications;
use M44\Managers\Players;
use M44\Managers\Teams;
use M44\Managers\Units;
use M44\Managers\Cards;
use M44\Helpers\Utils;
use M44\Board;

trait DrawCardsTrait
{
  public function stDrawCard($player = null)
  {
    // get a flag AirpowerTokenUsed if no card was played thus no new card to Draw
    // if a card was played continue
    if (Globals::isCampaign() && Globals::getAirPowerTokenUsed()) {
      Globals::setAirPowerTokenUsed(false);
      $this->nextState('endRound');
    } else { // standard case if a card was played continue
      // Discard played card
      $player = $player ?? Players::getActive();
      $card = Globals::isOverlord() ? $player->getOverlordCardInPlay() : $player->getCardInPlay();

      // Ambush card management
      $cards = Cards::getInPlayOfAll();
      foreach ($cards as $otherCard) {
        $owner = $otherCard->getPlayer();
        if ($owner == $player) {
          continue;
        }

        $oMethod = $otherCard->getDrawMethod();
        Cards::discard($otherCard);
        Notifications::discardCard($owner, $otherCard, false);

        $newCards = Cards::draw($oMethod['nDraw'], ['hand', $owner->getId()]);
        Notifications::drawCards($owner, $newCards);
        Cards::cannotPlayAirPower($owner);
      }

      $method = $card->getDrawMethod();

      Cards::discard($card);
      // add card with status 'played' in Globals::distributedCards
      if(Globals::isOverlord()) {
        $list = Globals::getDistributedCards();
        $teamId = $player ->getTeam()-> getId();
        $listCard = $list[$teamId];
        foreach ($listCard as $key => $ocard) {
          
          if ($ocard['cardId'] == $card->getId()) {
            $list[$teamId][$key]['played'] = true;
            $list[$teamId][$key]['inplay'] = false;
            
            Globals::setDistributedCards($list);
            break;
          }
        }
      }

      Notifications::discardCard($player, $card, false);

      if (($card->getType() == \CARD_FINEST_HOUR ||
          $card->getType() == \CARD_COUNTER_ATTACK && $card->getExtraDatas('copiedCardType') == \CARD_FINEST_HOUR)
        && Globals::getDeckReshuffle()
      ) {
        $n = Cards::reshuffle();
        Notifications::reshuffle($n);
      }

      // To do jump to same player OverlordPlayCard state if still some cards distributed
      if (Globals::isOverlord()) {
        // Is there still some cards distributed to be played in overlord mode ?
        $cardsOverlordDistributed = Cards::getCardsOverlordDistributed($player->getId());
        if (count($cardsOverlordDistributed) > 0) {
          $this->nextState('overlordPlayCard');
          return;
        } else {

          $nDraw = 2; // by default
          // TODO : to be changed if some card allow to draw more than 2 cards in case of Recon card
          $teamId = $player ->getTeam()-> getId();
          $distributedCards = Globals::getDistributedCards();
          foreach ($distributedCards[$teamId] as $c) {
            $card = Cards::get($c['cardId']);
            if ($card->getType() == \CARD_RECON) {
              $nDraw = 3;
              break;
            }            
          }


          // but not more than nbr of cards defined in scenario
          $scenario = Globals::getScenario();
          $info = $scenario['game_info'];
          $teamId = $player ->getTeam()-> getId();

          for($i = 1; $i <= 2; $i++) {
            if ($info['side_player' . $i] == $teamId) {
              $maxNCards = $info['cards_player' . $i];
              break;
            }
          }
          $nDraw = min($nDraw, $maxNCards - $player->getCards()->count());
              
          
          $cards = Cards::draw($nDraw, ['hand', $player->getId()]);
          if (is_null($cards)) {
            return;
          }
          Notifications::drawCards($player, $cards);
          Cards::cannotPlayAirPower($player);
          $this->nextState('endRound');
          return;
        }
      }

      // else draw cards for overlord and go to next player turn

      if ($method['nKeep'] == $method['nDraw']) {
        $cards = Cards::draw($method['nDraw'], ['hand', $player->getId()]);
        if (is_null($cards)) {
          return;
        }
        Notifications::drawCards($player, $cards);
        Cards::cannotPlayAirPower($player);
        $this->nextState('endRound');
      } else {
        $cards = Cards::draw($method['nDraw'], ['choice', $player->getId()]);
        if (is_null($cards)) {
          return;
        }
        Notifications::drawCardsAndKeep($player, $cards, $method['nKeep']);
        Globals::setNToKeep($method['nKeep']);
        $this->nextState('choice');
      }
    }
  }

  /*****
   * Card choice (eg for Recon)
   */
  public function argsDrawChoice()
  {
    $player = Players::getActive();
    $cards = Cards::getInLocation(['choice', $player->getId()]);
    return [
      'keep' => Globals::getNToKeep(),
      '_private' => [
        'active' => [
          'cards' => $cards,
        ],
      ],
    ];
  }

  public function actChooseCard($cardId, $choice)
  {
    $this->actChooseCards([$cardId], $choice);
  }

  public function actChooseCards($cardIds, $choice)
  {
    // keep the cards, remove the others
    self::checkAction('actChooseCard');
    Globals::incActionCount();
    $player = Players::getCurrent();
    $args = $this->argsDrawChoice();

    if (count($cardIds) != $args['keep']) {
      // TODO : only handling recon 1/1 card here
      throw new \BgaVisibleSystemException('Number of cards to keep not consistent with rules. Should not happen');
    }

    if (count(array_diff($cardIds, $args['_private']['active']['cards']->getIds())) != 0) {
      throw new \BgaVisibleSystemException('Those cards cannot be selected. Should not happen');
    }

    // If choice is keep, discard the others
    if ($choice == 0) {
      $cardIds = array_diff($player->getCardsChoice()->getIds(), $cardIds);
    }

    // Move selected cards to discard
    foreach ($cardIds as $cardId) {
      Cards::discard((int) $cardId);
    }
    $cards = Cards::get($cardIds);

    // Move other cards to hand
    $otherCards = $player->getCardsChoice();
    Cards::move($otherCards->getIds(), ['hand', $player->getId()]);
    Notifications::discardCard($player, $cards);
    Cards::cannotPlayAirPower($player);
    

    $this->nextState('endRound');
  }
}
