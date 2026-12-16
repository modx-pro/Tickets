<div class="ticket-file{$deleted}{$new}" data-id="{$id}">
    <a href="{$url|escape}" class="ticket-file-link" title="{$file|escape}" target="_blank">
        <div class="ticket-file-image-wrapper">
            <img src="{$thumb|escape}" class="ticket-file-image" alt="{$description|escape}"/>
        </div>
    </a>
    <div class="ticket-file-meta">
        <button type="button" class="ticket-file-delete">[[%ticket_file_delete]]</button>
        <button type="button" class="ticket-file-restore">[[%ticket_file_restore]]</button>
        <br/>
        <button type="button" class="ticket-file-insert">[[%ticket_file_insert]]</button>
        <br/>
        <input type="text" class="ticket-file-description" value="{$description|escape}" placeholder="[[%ticket_file_description]]" maxlength="500" />
        <br/>
        <span class="ticket-file-size">{$size} Kb</span>
    </div>
    <div class="ticket-file-template">
        <a href="{$url|escape}" title="{$name|escape}">
            <img src="{$thumb|escape}" alt="{$description|escape}"/>
        </a>
    </div>
</div>
<!--tickets_deleted  deleted-->
<!--tickets_new  new-->
