<div class="ticket-meta row" data-id="[[+id]]">
    <span class="col-md-5">
        <i class="glyphicon glyphicon-calendar"></i> [[+date_ago]]
        &nbsp;&nbsp;
        <i class="glyphicon glyphicon-user"></i> [[+fullname]]
    </span>
    <span class="col-md-2"><a href="[[~[[+section.id]]]]">
            <i class="glyphicon glyphicon-folder-open"></i> [[+section.pagetitle]]</a>
    </span>
    <span class="col-md-2">
        <span class="ticket-star[[+can_star]]">[[+stared]][[+unstared]] <span
                    class="ticket-star-count">[[+stars]]</span></span>
        &nbsp;&nbsp;
        <i class="glyphicon glyphicon-eye-open"></i> [[+views]]
    </span>
    <span class="pull-right ticket-rating[[+active]][[+inactive]]">
        <button type="button" class="vote plus[[+voted_plus]]" title="[[%ticket_like]]" aria-label="[[%ticket_like]]">
            <i class="glyphicon glyphicon-arrow-up"></i>
        </button>
        [[+can_vote]][[+cant_vote]]
        <button type="button" class="vote minus[[+voted_minus]]" title="[[%ticket_dislike]]" aria-label="[[%ticket_dislike]]">
            <i class="glyphicon glyphicon-arrow-down"></i>
        </button>
    </span>
</div>
[[+has_files]]

<!--tickets_can_vote <button type="button" class="vote rating" title="[[%ticket_refrain]]" aria-label="[[%ticket_refrain]]"><i class="glyphicon glyphicon-minus"></i></button>-->
<!--tickets_cant_vote <span class="rating[[+rating_positive]][[+rating_negative]]" title="[[%ticket_rating_total]] [[+rating_total]]: ↑[[+rating_plus]] [[%ticket_rating_and]] ↓[[+rating_minus]]">[[+rating]]</span>-->
<!--tickets_active  active-->
<!--tickets_inactive  inactive-->
<!--tickets_voted_plus  voted-->
<!--tickets_voted_minus  voted-->
<!--tickets_rating_positive  positive-->
<!--tickets_rating_negative  negative-->
<!--tickets_has_files
<ul class="ticket-files">
    <strong>[[%ticket_uploaded_files]]:</strong>
    [[+files]]
</ul>-->
<!--tickets_can_star  active-->
<!--tickets_stared <button type="button" class="stared star" aria-label="[[%ticket_author_stars]]"><i class="glyphicon glyphicon-star"></i></button>-->
<!--tickets_unstared <button type="button" class="unstared star" aria-label="[[%ticket_author_stars]]"><i class="glyphicon glyphicon-star"></i></button>-->