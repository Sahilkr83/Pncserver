<div class="pncs-tool" role="toolbar" aria-label="Formatting">
    <button type="button" @click="wrap('**','**')" title="Bold"><b>B</b></button>
    <button type="button" @click="wrap('*','*')" title="Italic"><i>I</i></button>
    <button type="button" @click="wrap('`','`')" title="Inline code">&lt;/&gt;</button>
    <button type="button" @click="wrap('\n```\n','\n```\n')" title="Code block">{ }</button>
    <button type="button" @click="prefix('- ')" title="List">•</button>
    <button type="button" @click="link()" title="Link">🔗</button>
</div>
