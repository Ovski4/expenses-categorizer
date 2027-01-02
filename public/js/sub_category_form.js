/**
 * Only expenses are essential or optional: hides the question for a revenue.
 */
const topCategory = document.getElementById('sub_category_topCategory');
const essential = document.getElementById('sub_category_essential').closest('.form-group');

const update = () => {
    essential.hidden = 'Revenues' === topCategory.selectedOptions[0]?.dataset.transactionType;
};

topCategory.addEventListener('change', update);
update();
