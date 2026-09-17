import AppLayout from '@/Layouts/AppLayout';
import { Head, router } from '@inertiajs/react';
import axios from 'axios';
import { CheckCircleIcon, ChevronDownIcon, ClipboardDocumentCheckIcon, PencilSquareIcon, PlusIcon, TrashIcon, XCircleIcon, XMarkIcon } from '@heroicons/react/24/outline';
import { useState } from 'react';

const emptyQuestion = () => ({ type: 'multiple_choice', prompt: '', options: ['', '', '', ''], correct_option: 0 });

export default function Manage({ courses, assessments, routePrefix, flashSuccess }) {
    const initialForm = () => ({ course_id: courses[0]?.id ?? '', type: 'quiz', title: '', instructions: '', attachment: null, due_at: '', random_question_count: 1, is_published: false, questions: [emptyQuestion(), emptyQuestion()] });
    const [form, setForm] = useState(initialForm);
    const [errors, setErrors] = useState({});
    const [saving, setSaving] = useState(false);
    const [grades, setGrades] = useState({});
    const [editingQuiz, setEditingQuiz] = useState(null);
    const [editForm, setEditForm] = useState(null);
    const [editErrors, setEditErrors] = useState({});
    const [savingEdit, setSavingEdit] = useState(false);
    const [expandedAttempts, setExpandedAttempts] = useState({});

    const updateQuestion = (index, changes) => setForm((current) => ({ ...current, questions: current.questions.map((question, i) => i === index ? { ...question, ...changes } : question) }));
    const submit = async (event) => {
        event.preventDefault(); setSaving(true); setErrors({});
        const payload = form.type === 'assignment'
            ? {
                course_id: form.course_id,
                type: form.type,
                title: form.title,
                instructions: form.instructions,
                attachment: form.attachment,
                due_at: form.due_at,
                is_published: form.is_published,
            }
            : {
                course_id: form.course_id,
                type: form.type,
                title: form.title,
                instructions: form.instructions,
                random_question_count: form.random_question_count,
                is_published: form.is_published,
                questions: form.questions,
            };
        router.post(route(`${routePrefix}.store`), payload, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => setForm(initialForm()),
            onError: (validationErrors) => setErrors(validationErrors),
            onFinish: () => setSaving(false),
        });
    };

    const grade = async (assessmentId, submission) => {
        const changes = grades[submission.id] ?? {};
        const value = {
            grade: changes.grade ?? submission.grade,
            feedback: changes.feedback ?? submission.feedback,
        };
        try { await axios.patch(route(`${routePrefix}.grade`, [assessmentId, submission.id]), value); router.reload({ only: ['assessments'] }); }
        catch (error) { alert(error.response?.data?.message || 'Correction impossible.'); }
    };

    const openQuizEditor = (assessment) => {
        setEditingQuiz(assessment);
        setEditErrors({});
        setEditForm({
            random_question_count: assessment.random_question_count,
            questions: assessment.questions.map((question) => ({ ...question, options: [...question.options] })),
        });
    };

    const updateEditedQuestion = (index, changes) => setEditForm((current) => ({
        ...current,
        questions: current.questions.map((question, questionIndex) => questionIndex === index ? { ...question, ...changes } : question),
    }));

    const removeEditedQuestion = (index) => setEditForm((current) => {
        const questions = current.questions.filter((_, questionIndex) => questionIndex !== index);

        return {
            ...current,
            questions,
            random_question_count: Math.min(current.random_question_count, Math.floor(questions.length / 2)),
        };
    });

    const saveQuizQuestions = async () => {
        setSavingEdit(true);
        setEditErrors({});

        try {
            await axios.patch(route(`${routePrefix}.update`, editingQuiz.id), editForm);
            setEditingQuiz(null);
            setEditForm(null);
            router.reload({ only: ['assessments'] });
        } catch (error) {
            setEditErrors(error.response?.data?.errors ?? { questions: [error.response?.data?.message || 'Modification impossible.'] });
        } finally {
            setSavingEdit(false);
        }
    };

    return <AppLayout header={<div><h1 className="text-2xl font-bold text-slate-900">Évaluations, quiz & devoirs</h1><p className="mt-1 text-sm text-slate-500">Créez des QCM, des questions Vrai/Faux et des devoirs à corriger.</p></div>}>
        <Head title="Évaluations" />
        <div className="grid gap-6 xl:grid-cols-[420px_minmax(0,1fr)] xl:items-start">
            <form onSubmit={submit} noValidate className="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm xl:sticky xl:top-6">
                <div className="flex items-center gap-3"><ClipboardDocumentCheckIcon className="h-7 w-7 text-emerald-600" /><h2 className="text-xl font-bold">Créer une évaluation</h2></div>
                {flashSuccess && <p className="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm font-semibold text-emerald-700">{flashSuccess}</p>}
                {Object.keys(errors).length > 0 && <div className="mt-4 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700"><p className="font-bold">Le devoir n’a pas été créé :</p><ul className="mt-1 list-disc pl-5">{Object.values(errors).flat().map((message, index) => <li key={index}>{message}</li>)}</ul></div>}
                <div className="mt-5 space-y-4">
                    <label className="block text-sm font-semibold">Cours<select value={form.course_id} onChange={(e) => setForm({ ...form, course_id: Number(e.target.value) })} className="mt-1 w-full rounded-xl border-slate-300">{courses.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</select></label>
                    <div className="grid grid-cols-2 gap-3"><button type="button" onClick={() => setForm({ ...form, type: 'quiz', attachment: null, due_at: '' })} className={`rounded-xl border p-3 font-semibold ${form.type === 'quiz' ? 'border-emerald-500 bg-emerald-50 text-emerald-700' : 'border-slate-200'}`}>Quiz</button><button type="button" onClick={() => setForm({ ...form, type: 'assignment' })} className={`rounded-xl border p-3 font-semibold ${form.type === 'assignment' ? 'border-emerald-500 bg-emerald-50 text-emerald-700' : 'border-slate-200'}`}>Devoir</button></div>
                    <label className="block text-sm font-semibold">Titre<input value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} className="mt-1 w-full rounded-xl border-slate-300" required /></label>
                    <label className="block text-sm font-semibold">Instructions<textarea value={form.instructions} onChange={(e) => setForm({ ...form, instructions: e.target.value })} rows="3" className="mt-1 w-full rounded-xl border-slate-300" /></label>
                    {form.type === 'assignment' && <div className="rounded-2xl border border-amber-200 bg-amber-50 p-4"><p className="text-sm font-semibold text-amber-900">Déposez le sujet et fixez la date limite. Les étudiants remettront ensuite leur réponse.</p><label className="mt-3 block text-sm font-semibold">Fichier du devoir<input type="file" accept=".pdf,.mp4,.jpg,.jpeg,.png,application/pdf,video/mp4,image/jpeg,image/png" onChange={(e) => setForm({ ...form, attachment: e.target.files?.[0] ?? null })} className="mt-1 block w-full rounded-xl border border-slate-300 bg-white p-2 text-sm" required /></label><p className="mt-1 text-xs text-slate-600">PDF, MP4, JPG ou PNG — 100 Mo maximum.</p><label className="mt-3 block text-sm font-semibold">Date limite de remise<input type="datetime-local" value={form.due_at} onChange={(e) => setForm({ ...form, due_at: e.target.value })} className="mt-1 w-full rounded-xl border-slate-300 bg-white" required /></label></div>}
                    {form.type === 'quiz' && <>
                        <label className="block text-sm font-semibold">Questions tirées par tentative<input type="number" min="1" max={Math.floor(form.questions.length / 2)} value={form.random_question_count} onChange={(e) => setForm({ ...form, random_question_count: Number(e.target.value) })} className="mt-1 w-full rounded-xl border-slate-300" /><span className="mt-1 block text-xs font-normal text-slate-500">Prévoyez deux groupes distincts : avec {form.questions.length} questions, le maximum est {Math.floor(form.questions.length / 2)} par tentative.</span></label>
                        <div className="space-y-4">{form.questions.map((question, index) => <div key={index} className="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                            <div className="flex justify-between gap-2"><strong>Question {index + 1}</strong>{form.questions.length > 2 && <button type="button" onClick={() => setForm({ ...form, questions: form.questions.filter((_, i) => i !== index), random_question_count: Math.min(form.random_question_count, Math.floor((form.questions.length - 1) / 2)) })} className="text-red-600"><TrashIcon className="h-5 w-5" /></button>}</div>
                            <select value={question.type} onChange={(e) => updateQuestion(index, { type: e.target.value, options: e.target.value === 'true_false' ? ['Vrai', 'Faux'] : ['', '', '', ''], correct_option: 0 })} className="mt-3 w-full rounded-xl border-slate-300 text-sm"><option value="multiple_choice">QCM</option><option value="true_false">Vrai / Faux</option></select>
                            <textarea placeholder="Énoncé" value={question.prompt} onChange={(e) => updateQuestion(index, { prompt: e.target.value })} className="mt-3 w-full rounded-xl border-slate-300 text-sm" required />
                            <div className="mt-3 space-y-2">{question.options.map((option, optionIndex) => <label key={optionIndex} className="flex items-center gap-2"><input type="radio" checked={question.correct_option === optionIndex} onChange={() => updateQuestion(index, { correct_option: optionIndex })} /><input disabled={question.type === 'true_false'} value={option} onChange={(e) => updateQuestion(index, { options: question.options.map((o, i) => i === optionIndex ? e.target.value : o) })} placeholder={`Réponse ${optionIndex + 1}`} className="w-full rounded-lg border-slate-300 text-sm" required /></label>)}</div>
                        </div>)}</div>
                        <button type="button" onClick={() => setForm({ ...form, questions: [...form.questions, emptyQuestion()], random_question_count: Math.min(form.random_question_count, form.questions.length + 1) })} className="inline-flex items-center text-sm font-semibold text-emerald-700"><PlusIcon className="mr-1 h-5 w-5" />Ajouter une question</button>
                    </>}
                    <label className="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" checked={form.is_published} onChange={(e) => setForm({ ...form, is_published: e.target.checked })} className="rounded text-emerald-600" />Publier immédiatement</label>
                    <button disabled={saving || !courses.length} className="w-full rounded-xl bg-emerald-600 px-4 py-3 font-semibold text-white hover:bg-emerald-700 disabled:opacity-50">{saving ? 'Enregistrement...' : form.type === 'assignment' ? 'Créer le devoir' : 'Créer le quiz'}</button>
                </div>
            </form>

            <div className="space-y-5">{assessments.length === 0 ? <div className="rounded-3xl border border-dashed border-slate-300 bg-white p-12 text-center text-slate-500">Aucune évaluation créée.</div> : assessments.map((assessment) => <article key={assessment.id} className="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm">
                <div className="flex flex-wrap items-start justify-between gap-4"><div><div className="flex gap-2"><span className="rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-700">{assessment.type === 'quiz' ? 'Quiz' : 'Devoir'}</span><span className="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold">{assessment.course.name}</span></div><h2 className="mt-3 text-xl font-bold">{assessment.title}</h2><p className="mt-2 text-sm text-slate-500">{assessment.instructions || 'Aucune instruction.'}</p>{assessment.attachment_url && <a href={assessment.attachment_url} className="mt-2 inline-block text-sm font-semibold text-emerald-700 underline">Télécharger le sujet : {assessment.attachment_name}</a>}</div><label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={assessment.is_published} onChange={async (e) => { await axios.patch(route(`${routePrefix}.publication`, assessment.id), { is_published: e.target.checked }); router.reload({ only: ['assessments'] }); }} />Publié</label></div>
                {assessment.type === 'quiz' ? <div className="mt-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <p className="text-sm font-semibold text-slate-600">{assessment.random_question_count} question(s) tirée(s) parmi {assessment.questions_count}</p>
                        <button type="button" onClick={() => openQuizEditor(assessment)} className="inline-flex items-center rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm font-semibold text-emerald-700 hover:bg-emerald-100"><PencilSquareIcon className="mr-2 h-5 w-5" />Modifier les questions</button>
                    </div>
                    <div className="mt-4 space-y-3">
                        <h3 className="font-bold">Résultats ({assessment.student_results.length} étudiant(s))</h3>
                        {assessment.student_results.length === 0 ? <p className="text-sm text-slate-500">Aucune tentative terminée.</p> : assessment.student_results.map((studentResult) => {
                            const resultKey = `${assessment.id}-${studentResult.student_id}`;
                            const isExpanded = Boolean(expandedAttempts[resultKey]);

                            return <div key={studentResult.student_id} className="overflow-hidden rounded-xl border border-slate-200 bg-slate-50 text-sm">
                                <button type="button" onClick={() => setExpandedAttempts((current) => ({ ...current, [resultKey]: !current[resultKey] }))} className="flex w-full items-center justify-between gap-4 px-4 py-3 text-left">
                                    <span><span className="font-semibold">{studentResult.student}</span><span className="ml-3 text-xs text-slate-500">{studentResult.attempts.length} tentative(s) · {isExpanded ? 'Masquer le détail' : 'Voir le détail'}</span></span>
                                    <span className="flex items-center gap-2 font-bold text-emerald-700">Meilleur résultat : {studentResult.best_percentage}%<ChevronDownIcon className={`h-4 w-4 transition ${isExpanded ? 'rotate-180' : ''}`} /></span>
                                </button>
                                {isExpanded && <div className="space-y-4 border-t border-slate-200 bg-white p-4">{studentResult.attempts.map((attempt, attemptIndex) => <div key={attempt.id} className="rounded-2xl border border-slate-200 p-4">
                                    <div className="flex flex-wrap items-center justify-between gap-2"><h4 className="font-bold">Tentative {attemptIndex + 1}</h4><span className="font-bold text-emerald-700">{attempt.score}/{attempt.total} — {attempt.percentage}%</span></div>
                                    <div className="mt-3 space-y-3">{attempt.answers.map((answer, answerIndex) => <div key={answerIndex} className="rounded-xl bg-slate-50 p-4">
                                        <div className="flex items-start gap-2">{answer.is_correct ? <CheckCircleIcon className="mt-0.5 h-5 w-5 shrink-0 text-emerald-600" /> : <XCircleIcon className="mt-0.5 h-5 w-5 shrink-0 text-red-600" />}<p className="font-semibold text-slate-900">{answerIndex + 1}. {answer.question}</p></div>
                                        <p className={`mt-2 pl-7 font-medium ${answer.is_correct ? 'text-emerald-700' : 'text-red-700'}`}>Réponse de l’étudiant : {answer.student_answer}</p>
                                        {!answer.is_correct && <p className="mt-1 pl-7 text-slate-600">Bonne réponse : {answer.correct_answer}</p>}
                                    </div>)}</div>
                                </div>)}</div>}
                            </div>;
                        })}
                    </div>
                </div> : <div className="mt-5 space-y-3"><div><h3 className="font-bold">Copies remises par les étudiants ({assessment.submissions.length})</h3><p className="mt-1 text-sm text-slate-500">Téléchargez une copie, puis saisissez uniquement une note et un feedback écrit.</p></div>{assessment.submissions.length === 0 ? <p className="text-sm text-slate-500">Aucun étudiant n’a encore déposé de copie.</p> : assessment.submissions.map((submission) => <div key={submission.id} className="rounded-2xl border border-slate-200 p-4"><div className="flex flex-wrap justify-between gap-3"><div><p className="font-semibold">{submission.student}</p><a href={submission.download_url} className="text-sm text-emerald-700 underline">Télécharger : {submission.original_name}</a></div>{submission.grade !== null && <span className="font-bold text-emerald-700">{submission.grade}/100</span>}</div><div className="mt-3 grid gap-2 sm:grid-cols-[100px_1fr_auto]"><input type="number" min="0" max="100" placeholder="Note /100" defaultValue={submission.grade ?? ''} onChange={(e) => setGrades({ ...grades, [submission.id]: { ...(grades[submission.id] ?? {}), grade: e.target.value } })} className="rounded-xl border-slate-300" /><input placeholder="Feedback écrit obligatoire" defaultValue={submission.feedback ?? ''} onChange={(e) => setGrades({ ...grades, [submission.id]: { ...(grades[submission.id] ?? {}), feedback: e.target.value } })} className="rounded-xl border-slate-300" /><button type="button" onClick={() => grade(assessment.id, submission)} className="rounded-xl bg-emerald-600 px-4 py-2 font-semibold text-white">{submission.grade !== null && submission.feedback ? 'Modifier la correction' : 'Enregistrer la correction'}</button></div></div>)}</div>}
                <button type="button" onClick={async () => { if (confirm('Supprimer cette évaluation ?')) { await axios.delete(route(`${routePrefix}.destroy`, assessment.id)); router.reload({ only: ['assessments'] }); } }} className="mt-5 inline-flex items-center text-sm font-semibold text-red-600"><TrashIcon className="mr-1 h-5 w-5" />Supprimer</button>
            </article>)}</div>
        </div>

        {editingQuiz && editForm && <div className="fixed inset-0 z-50 overflow-y-auto bg-slate-950/60 p-4">
            <div className="mx-auto my-8 max-w-4xl rounded-3xl bg-white p-6 shadow-xl">
                <div className="flex items-start justify-between gap-4">
                    <div><h2 className="text-2xl font-bold">Modifier les questions</h2><p className="mt-1 text-sm text-slate-500">{editingQuiz.title}</p></div>
                    <button type="button" onClick={() => { setEditingQuiz(null); setEditForm(null); }} className="rounded-lg p-2 text-slate-500 hover:bg-slate-100" aria-label="Fermer"><XMarkIcon className="h-6 w-6" /></button>
                </div>

                {Object.keys(editErrors).length > 0 && <div className="mt-4 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700"><ul className="list-disc pl-5">{Object.values(editErrors).flat().map((message, index) => <li key={index}>{message}</li>)}</ul></div>}

                <label className="mt-5 block text-sm font-semibold">Questions tirées par tentative<input type="number" min="1" max={Math.floor(editForm.questions.length / 2)} value={editForm.random_question_count} onChange={(event) => setEditForm({ ...editForm, random_question_count: Number(event.target.value) })} className="mt-1 w-full rounded-xl border-slate-300" /><span className="mt-1 block text-xs font-normal text-slate-500">Maximum actuel : {Math.floor(editForm.questions.length / 2)} question(s) par tentative.</span></label>

                <div className="mt-5 space-y-4">{editForm.questions.map((question, questionIndex) => <div key={question.id ?? `new-${questionIndex}`} className="rounded-2xl border border-slate-200 bg-slate-50 p-4">
                    <div className="flex items-center justify-between gap-3"><strong>Question {questionIndex + 1}</strong>{editForm.questions.length > 2 && <button type="button" onClick={() => removeEditedQuestion(questionIndex)} className="inline-flex items-center text-sm font-semibold text-red-600"><TrashIcon className="mr-1 h-5 w-5" />Retirer</button>}</div>
                    <select value={question.type} onChange={(event) => updateEditedQuestion(questionIndex, { type: event.target.value, options: event.target.value === 'true_false' ? ['Vrai', 'Faux'] : ['', '', '', ''], correct_option: 0 })} className="mt-3 w-full rounded-xl border-slate-300 text-sm"><option value="multiple_choice">QCM</option><option value="true_false">Vrai / Faux</option></select>
                    <textarea value={question.prompt} onChange={(event) => updateEditedQuestion(questionIndex, { prompt: event.target.value })} placeholder="Énoncé" className="mt-3 w-full rounded-xl border-slate-300 text-sm" />
                    <div className="mt-3 space-y-2">{question.options.map((option, optionIndex) => <label key={optionIndex} className="flex items-center gap-2"><input type="radio" checked={question.correct_option === optionIndex} onChange={() => updateEditedQuestion(questionIndex, { correct_option: optionIndex })} /><input disabled={question.type === 'true_false'} value={option} onChange={(event) => updateEditedQuestion(questionIndex, { options: question.options.map((value, index) => index === optionIndex ? event.target.value : value) })} placeholder={`Réponse ${optionIndex + 1}`} className="w-full rounded-lg border-slate-300 text-sm" /></label>)}</div>
                </div>)}</div>

                <button type="button" onClick={() => setEditForm({ ...editForm, questions: [...editForm.questions, emptyQuestion()] })} className="mt-4 inline-flex items-center text-sm font-semibold text-emerald-700"><PlusIcon className="mr-1 h-5 w-5" />Ajouter une question</button>

                <div className="mt-6 flex flex-wrap justify-end gap-3"><button type="button" onClick={() => { setEditingQuiz(null); setEditForm(null); }} className="rounded-xl border border-slate-300 px-5 py-3 font-semibold text-slate-700">Annuler</button><button type="button" onClick={saveQuizQuestions} disabled={savingEdit} className="rounded-xl bg-emerald-600 px-5 py-3 font-semibold text-white disabled:opacity-50">{savingEdit ? 'Enregistrement...' : 'Enregistrer les modifications'}</button></div>
            </div>
        </div>}
    </AppLayout>;
}
