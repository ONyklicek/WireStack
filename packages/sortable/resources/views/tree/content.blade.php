{{-- The tree as a page's whole content — what a `Page` composing WithTree
     names in its `$view`. A component that wants the tree beside other things
     includes `wire-sortable::tree.tree` with `$this->treeViewData()`. --}}
@include('wire-sortable::tree.tree', $this->treeViewData())
