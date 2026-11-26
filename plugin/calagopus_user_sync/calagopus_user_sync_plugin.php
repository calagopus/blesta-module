<?php
/**
 * Calagopus User Sync plugin handler
 *
 * Lets the Calagopus module delete a client's panel user when the client is deleted, since
 * Blesta only dispatches events to plugins.
 *
 * @package blesta
 * @subpackage blesta.plugins.calagopus_user_sync
 * @copyright Copyright (c) 2024, Calagopus
 * @link https://calagopus.com Calagopus
 */
class CalagopusUserSyncPlugin extends Plugin
{
    /**
     * Initializes the plugin
     */
    public function __construct()
    {
        Language::loadLang('calagopus_user_sync_plugin', null, dirname(__FILE__) . DS . 'language' . DS);
        $this->loadConfig(dirname(__FILE__) . DS . 'config.json');
    }

    /**
     * Returns all events to be registered for this plugin
     *
     * @return array A numerically indexed array containing the event name and callback
     */
    public function getEvents()
    {
        return [
            [
                'event' => 'Clients.deleteBefore',
                'callback' => ['this', 'deletePanelUser']
            ]
        ];
    }

    /**
     * Deletes the client's panel user through the Calagopus module, aborting the client deletion
     * on failure. Errors must be set on the event: exceptions thrown here are discarded by Blesta.
     *
     * @param Blesta\Core\Util\Events\Common\EventInterface $event The event to process
     */
    public function deletePanelUser($event)
    {
        Loader::loadModels($this, ['Clients', 'ModuleManager']);

        $params = $event->getParams();
        $client_id = $params['client_id'] ?? null;

        // Clients.deleteBefore runs before Blesta's own checks, so skip clients it will refuse to delete
        if (!$client_id
            || !$this->Clients->get($client_id, false)
            || !$this->Clients->validateClientDeleteable($client_id)
        ) {
            return;
        }

        $module = $this->ModuleManager->getByClass('calagopus', Configure::get('Blesta.company_id'));
        if (empty($module[0]->id)) {
            return;
        }

        $result = $this->ModuleManager->moduleRpc($module[0]->id, 'deletePanelUser', [$client_id]);

        if (($errors = $this->ModuleManager->errors())) {
            $event->setErrors($errors);
        } elseif ($result !== true) {
            $event->setErrors(
                ['CalagopusUserSync' => ['delete' => Language::_('CalagopusUserSyncPlugin.!error.delete_failed', true)]]
            );
        }
    }
}
