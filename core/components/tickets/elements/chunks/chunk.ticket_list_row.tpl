<div class="tickets-row">
    <h3 class="title"><a href="[[~[[+id]]]]">[[+pagetitle]]</a></h3>
    <div class="content">
        [[+introtext]]<br/>
        <a href="[[~[[+id]]]]#cut" class="btn btn-default ticket-read-more">[[%ticket_read_more]]</a>
    </div>
    <div class="ticket-meta row" data-id="[[+id]]">
        <span class="col-md-5">
            <i class="glyphicon glyphicon-calendar"></i> [[+date_ago]]
            &nbsp;&nbsp;
            <i class="glyphicon glyphicon-user"></i> [[+fullname]]
        </span>
        <span class="col-md-2"><a href="[[~[[+section.id]]]]"><i class="glyphicon glyphicon-folder-open"></i> [[+section.pagetitle]]</a></span>
        <span class="col-md-3">
            <span class="ticket-star[[+can_star]]">[[+stared]][[+unstared]] <span
                        class="ticket-star-count">[[+stars]]</span></span>
            &nbsp;&nbsp;
            <i class="glyphicon glyphicon-eye-open"></i> [[+views]]
            &nbsp;&nbsp;
            <a href="[[~[[+id]]]][[+comments_anchor:default=`#comments`]]"><i class="glyphicon glyphicon-comment"></i> [[+comments]]</a>  [[+new_comments]]
        </span>
        <span class="col-md-2 pull-right ticket-rating[[+active]][[+inactive]]">
            <button type="button" class="vote plus[[+voted_plus]]" title="[[%ticket_like]]" aria-label="[[%ticket_like]]"><i class="glyphicon glyphicon-arrow-up"></i></button>
            [[+can_vote]][[+cant_vote]]
            <button type="button" class="vote minus[[+voted_minus]]" title="[[%ticket_dislike]]" aria-label="[[%ticket_dislike]]"><i
                        class="glyphicon glyphicon-arrow-down"></i></button>
        </span>
    </div>
</div>
<!--tickets_can_vote <button type="button" class="vote rating" title="[[%ticket_refrain]]" aria-label="[[%ticket_refrain]]"><i class="glyphicon glyphicon-minus"></i></button>-->
<!--tickets_cant_vote <span class="rating[[+rating_positive]][[+rating_negative]]" title="[[%ticket_rating_total]] [[+rating_total]]: ↑[[+rating_plus]] [[%ticket_rating_and]] ↓[[+rating_minus]]">[[+rating]]</span>-->
<!--tickets_new_comments <span class="ticket-new-comments">+[[+new_comments]]</span>-->
<!--tickets_active  active-->
<!--tickets_inactive  inactive-->
<!--tickets_voted_plus  voted-->
<!--tickets_voted_minus  voted-->
<!--tickets_rating_positive  positive-->
<!--tickets_rating_negative  negative-->
<!--tickets_can_star  active-->
<!--tickets_stared <button type="button" class="stared star" aria-label="[[%ticket_author_stars]]"><i class="glyphicon glyphicon-star"></i></button>-->
<!--tickets_unstared <button type="button" class="unstared star" aria-label="[[%ticket_author_stars]]"><i class="glyphicon glyphicon-star"></i></button>-->