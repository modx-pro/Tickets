<?php
namespace tickets\Model;

use PDO;
use xPDO\xPDO;

/**
 * Class TicketComment
 *
 *
 * @package tickets\Model
 */
class TicketComment extends \xPDO\Om\xPDOSimpleObject
{

    public $class_key = 'tickets\Model\TicketComment';


    /**
     * @param string $alias
     * @param null $criteria
     * @param bool $cacheFlag
     *
     * @return array
     */
    public function & getMany($alias, $criteria = null, $cacheFlag = true)
    {
        if ($alias == 'Attachments' || $alias == 'Votes') {
            $criteria = array('class' => $this->class_key);
        }

        return parent::getMany($alias, $criteria, $cacheFlag);
    }


    /**
     * @param mixed $obj
     * @param string $alias
     *
     * @return bool
     */
    public function addMany(& $obj, $alias = '')
    {
        $added = false;
        if (is_array($obj)) {
            /** @var xPDOObject $o */
            foreach ($obj as $o) {
                if (is_object($o)) {
                    $o->set('class', $this->class_key);
                    $added = parent::addMany($obj, $alias);
                }
            }

            return $added;
        } else {
            return parent::addMany($obj, $alias);
        }
    }


    /**
     * Try to clear cache of ticket
     *
     * @return bool
     */
    public function clearTicketCache()
    {
        // TicketLatest feeds go stale on comment changes regardless
        // of the resource-cache setting below (#254). Inline version
        // bump: avoids a second Tickets service construction; this is
        // the single bump point for comment saves (saveComment relies
        // on the processor afterSave -> clearTicketCache path).
        $latestVersion = (int)$this->xpdo->cacheManager->get('tickets/latest.version');
        $latestVersion++;
        $this->xpdo->cacheManager->set('tickets/latest.version', $latestVersion);
        $this->xpdo->cacheManager->delete('tickets/latest.comments');
        $this->xpdo->cacheManager->delete('tickets/latest.tickets');
        $clear = $this->xpdo->getOption('tickets.clear_cache_on_comment_save');
        if (!empty($clear) && $clear != 'false') {
            /** @var TicketThread $thread */
            $thread = $this->getOne('Thread');
            /** @var modResource|Ticket $ticket */
            if ($ticket = $this->xpdo->getObject('MODX\Revolution\modResource', $thread->get('resource'))) {
                if (method_exists($ticket, 'clearCache')) {
                    $ticket->clearCache();

                    return true;
                }
            }
        }

        return false;
    }


    /**
     * Move comment from one thread to another and clear cache of its tickets
     *
     * @param int $from
     * @param int $to
     *
     * @return bool
     */
    public function changeThread($from, $to)
    {
        /** @var TicketThread $old_thread */
        $old_thread = $this->xpdo->getObject('tickets\Model\TicketThread', $from);
        /** @var TicketThread $new_thread */
        $new_thread = $this->xpdo->getObject('tickets\Model\TicketThread', $to);

        if ($new_thread && $old_thread) {
            $this->set('thread', $to);
            $this->save();

            $children = $this->getMany('Children');
            /** @var TicketComment $child */
            foreach ($children as $child) {
                // Move the whole subtree: thread changes, parent stays.
                $child->changeThread($from, $to);
            }

            $old_thread->updateLastComment();
            /** @var modResource|Ticket $ticket */
            if ($ticket = $this->xpdo->getObject('MODX\Revolution\modResource', $old_thread->get('resource'))) {
                if (method_exists($ticket, 'clearCache')) {
                    $ticket->clearCache();
                }
            }

            $new_thread->updateLastComment();
            /** @var modResource|Ticket $ticket */
            if ($ticket = $this->xpdo->getObject('MODX\Revolution\modResource', $new_thread->get('resource'))) {
                if (method_exists($ticket, 'clearCache')) {
                    $ticket->clearCache();
                }
            }

            // Feeds listing comments of the old/new thread go stale (#254).
            $latestVersion = (int)$this->xpdo->cacheManager->get('tickets/latest.version');
            $latestVersion++;
            $this->xpdo->cacheManager->set('tickets/latest.version', $latestVersion);

            return true;
        }

        return false;
    }


    /**
     * Update comment rating
     *
     * @return array
     */
    public function updateRating()
    {
        $rating = array('rating' => 0, 'rating_plus' => 0, 'rating_minus' => 0);

        $q = $this->xpdo->newQuery('tickets\Model\TicketVote', array('id' => $this->id, 'class' => 'tickets\Model\TicketComment'));
        $q->select('value');
        if ($q->prepare() && $q->stmt->execute()) {
            while ($value = $q->stmt->fetch(PDO::FETCH_COLUMN)) {
                $rating['rating'] += $value;
                if ($value > 0) {
                    $rating['rating_plus'] += $value;
                } else {
                    $rating['rating_minus'] += $value;
                }
            }
            $this->fromArray($rating);
            $this->save();
        }

        return $rating;
    }


    /**
     * @param null $cacheFlag
     *
     * @return bool
     */
    public function save($cacheFlag = null)
    {
        $action = $this->isNew() || $this->isDirty('deleted') || $this->isDirty('published');
        $enabled = $this->get('published') && !$this->get('deleted');
        $new_parent = $this->isDirty('thread');
        $save = parent::save($cacheFlag);

        /** @var TicketThread $thread */
        $thread = $this->getOne('Thread');

        /** @var TicketAuthor $profile */
        if ($profile = $this->xpdo->getObject('tickets\Model\TicketAuthor', $this->get('createdby'))) {
            if ($action && $enabled) {
                $profile->addAction('comment', $this->id, $thread->get('resource'), $this->get('createdby'));
            } elseif (!$enabled) {
                $profile->removeAction('comment', $this->id, $this->get('createdby'));
            } elseif ($new_parent) {
                $profile->removeAction('comment', $this->id, $this->get('createdby'));
                $profile->addAction('comment', $this->id, $thread->get('resource'), $this->get('createdby'));
            }
        }

        return $save;
    }


    /**
     * @param array $ancestors
     *
     * @return bool
     */
    public function remove(array $ancestors = array())
    {
        $collection = $this->xpdo->getIterator('tickets\Model\TicketComment', array('parent' => $this->id));
        /** @var TicketComment $item */
        foreach ($collection as $item) {
            $item->remove();
        }

        /** @var TicketAuthor $profile */
        if ($profile = $this->xpdo->getObject('tickets\Model\TicketAuthor', $this->get('createdby'))) {
            $profile->removeAction('comment', $this->id, $this->get('createdby'));
        }

        return parent::remove($ancestors);
    }
}
